<?php
/**
 * Copyright (c) 2017 Cornell University
 *
 *  Licensed under the Apache License, Version 2.0 (the "License");
 *  you may not use this file except in compliance with the License.
 *  You may obtain a copy of the License at
 *
 *  http://www.apache.org/licenses/LICENSE-2.0
 *
 *  Unless required by applicable law or agreed to in writing, software
 *  distributed under the License is distributed on an "AS IS" BASIS,
 *  WITHOUT WARRANTIES OR CONDITIONS OF ANY KIND, either express or implied.
 *  See the License for the specific language governing permissions and
 *  limitations under the License.
 */

namespace App\VacReqBundle\Util;

use App\VacReqBundle\Entity\VacReqProtectedTimeOff;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\ContainerInterface;

//Balance computation for Protected Time Off (faculty sick leave).
//Paid bucket: institutional accrual (flat N hours per month, capped per calendar year)
// plus auto-computed carry over from prior years (capped).
//Unpaid bucket: a flat grant at the start of each calendar year; does not carry over.
//Balances are computed per calendar year (January 1 - December 31), per NYS Labor Law 196-b.
class VacReqProtectedUtil
{

    protected $em;
    protected $security;
    protected $container;

    public function __construct( EntityManagerInterface $em, Security $security, ContainerInterface $container ) {
        $this->em = $em;
        $this->security = $security;
        $this->container = $container;
    }

    //get a protected time off site parameter (VacReqSiteParameter) with a default fallback
    public function getParamValue( $parameter, $default=null ) {
        $userSecUtil = $this->container->get('user_security_utility');
        $value = $userSecUtil->getSiteSettingParameter($parameter,'vacreq');
        if( $value === null || $value === false || $value === '' ) {
            return $default;
        }
        return $value;
    }

    public function getEarnedHours() {
        return $this->getParamValue('protectedTimeEarnedHours',1);
    }
    public function getWorkedHours() {
        return $this->getParamValue('protectedTimeWorkedHours',30);
    }
    public function getBenefitsGuideUrl() {
        return $this->getParamValue('protectedBenefitsGuideUrl',
            'https://postdocs.weill.cornell.edu/sites/default/files/2026_wcm_benefits_guide_3.pdf#page=17');
    }
    public function getMonthlyAccrualHours() {
        return $this->getParamValue('protectedMonthlyAccrualHours',7);
    }
    public function getAnnualCapHours() {
        return $this->getParamValue('protectedAnnualCapHours',84);
    }
    public function getStatutoryCapHours() {
        return $this->getParamValue('protectedStatutoryCapHours',56);
    }
    public function getUnpaidHoursPerYear() {
        return $this->getParamValue('protectedUnpaidHoursPerYear',32);
    }
    public function getCarryOverCapHours() {
        return $this->getParamValue('protectedCarryOverCapHours',56);
    }
    public function isEnabled() {
        $enabled = $this->getParamValue('enableProtectedTimeOff',null);
        //enabled by default unless explicitly disabled (set to false in site settings)
        if( $enabled === null ) {
            return true;
        }
        return $enabled;
    }

    //SUM of period hours of approved requests for the given user, calendar year and leave type
    public function getUsedHours( $user, $year, $leaveType='paid' ) {
        $repository = $this->em->getRepository(VacReqProtectedTimeOff::class);
        $dql = $repository->createQueryBuilder("request");

        $dql->select('SUM(period.quantityHours)');

        $dql->leftJoin("request.user", "user");
        $dql->leftJoin("request.periods", "period");

        $dql->where("user.id = :userId AND request.status = :status AND request.leaveType = :leaveType");
        $dql->andWhere("YEAR(period.startDate) = :year");

        $query = $dql->getQuery();
        $query->setParameter('userId', $user->getId())
            ->setParameter('status', 'approved')
            ->setParameter('leaveType', $leaveType)
            ->setParameter('year', $year);

        $res = $query->getSingleScalarResult();

        if( !$res ) {
            return 0;
        }
        return round($res,2);
    }

    //months employed inside the calendar year, counting both boundary months
    //(e.g. hired March 15 => March through the current month are accrued)
    public function getAccruedMonths( $user, $year ) {
        $today = new \DateTime();
        $currentYear = (int)$today->format('Y');
        $year = (int)$year;

        if( $year > $currentYear ) {
            return 0;
        }

        $yearStart = new \DateTime($year."-01-01");
        $yearEnd = new \DateTime($year."-12-31");

        //for the current year accrue only up to today; for past years up to Dec 31
        $effectiveEnd = $yearEnd;
        if( $year == $currentYear && $today < $yearEnd ) {
            $effectiveEnd = $today;
        }

        $effectiveStart = $yearStart;

        if( $user ) {
            $userStartEndDates = $user->getEmploymentStartEndDates(false);
            $hireDate = $userStartEndDates['startDate'];
            $terminationDate = $userStartEndDates['endDate'];

            if( $hireDate && $hireDate > $effectiveStart ) {
                $effectiveStart = $hireDate;
            }
            if( $terminationDate && $terminationDate < $effectiveEnd ) {
                $effectiveEnd = $terminationDate;
            }
        }

        if( $effectiveEnd < $effectiveStart ) {
            return 0;
        }

        //count calendar months touched, both boundary months included
        $months = ((int)$effectiveEnd->format('Y') - (int)$effectiveStart->format('Y')) * 12
            + ((int)$effectiveEnd->format('n') - (int)$effectiveStart->format('n')) + 1;

        if( $months > 12 ) {
            $months = 12;
        }
        if( $months < 0 ) {
            $months = 0;
        }

        return $months;
    }

    //institutional accrual: flat N hours per worked month, capped per calendar year
    public function getAccruedHours( $user, $year ) {
        $months = $this->getAccruedMonths($user, $year);
        $accrued = $months * $this->getMonthlyAccrualHours();
        $cap = $this->getAnnualCapHours();
        if( $accrued > $cap ) {
            $accrued = $cap;
        }
        return $accrued;
    }

    //auto computed carry over: unused paid balance of prior years capped per year,
    //accumulating iteratively: carry(y) = min(cap, accrued(y) + carry(y-1) - usedPaid(y))
    public function getCarryOverHours( $user, $year ) {
        $year = (int)$year;

        $cap = $this->getCarryOverCapHours();
        if( !$cap ) {
            return 0;
        }

        //start iterating at the earliest relevant year: hire year if known,
        //otherwise the earliest year the user has any protected request in,
        //bounded to 10 years back (any older carry over is capped away anyway)
        $startYear = $year - 10;

        if( $user ) {
            $userStartEndDates = $user->getEmploymentStartEndDates(false);
            $hireDate = $userStartEndDates['startDate'];
            if( $hireDate ) {
                $hireYear = (int)$hireDate->format('Y');
                if( $hireYear > $startYear ) {
                    $startYear = $hireYear;
                }
            }
        }

        $carry = 0;
        for( $y = $startYear; $y < $year; $y++ ) {
            $available = $this->getAccruedHours($user, $y) + $carry;
            $used = $this->getUsedHours($user, $y, 'paid');
            $carry = min($cap, max(0, $available - $used));
        }

        return round($carry,2);
    }

    public function getUnpaidUsedHours( $user, $year ) {
        return $this->getUsedHours($user, $year, 'unpaid');
    }

    public function getUnpaidRemainingHours( $user, $year ) {
        $remaining = $this->getUnpaidHoursPerYear() - $this->getUnpaidUsedHours($user, $year);
        if( $remaining < 0 ) {
            $remaining = 0;
        }
        return round($remaining,2);
    }

    //total paid hours available to use this year: accrued + carry over
    public function getAvailablePaidHours( $user, $year ) {
        return round($this->getAccruedHours($user, $year) + $this->getCarryOverHours($user, $year),2);
    }

    //admin can always edit; owner can edit while pending/canceled (per VacReqPermissionVoter);
    //the voter check additionally requires the VacReqProtectedTimeOff permission object row
    //(created by the admin "sync db" action), hence the owner fallback below
    public function canUpdateProtected( $entity ) {
        if( $this->security->isGranted('ROLE_VACREQ_ADMIN') ) {
            return true;
        }
        if( $this->security->isGranted("update", $entity) ) {
            return true;
        }
        $user = $this->security->getUser();
        if( !$user ) {
            return false;
        }
        $isOwner = ( $entity->getUser() && $entity->getUser()->getId() == $user->getId() ) ||
            ( $entity->getSubmitter() && $entity->getSubmitter()->getId() == $user->getId() );
        if( $isOwner && ( $entity->getStatus() == 'pending' || $entity->getStatus() == 'canceled' ) ) {
            return true;
        }
        return false;
    }

    //approvers/admins (changestatus permission); admin fallback does not need the synced permission object
    public function canChangeStatusProtected( $entity ) {
        if( $this->security->isGranted('ROLE_VACREQ_ADMIN') ) {
            return true;
        }
        return $this->security->isGranted("changestatus", $entity);
    }

    public function canReadProtected( $entity ) {
        if( $this->security->isGranted('ROLE_VACREQ_ADMIN') ) {
            return true;
        }
        if( $this->security->isGranted("read", $entity) ) {
            return true;
        }
        $user = $this->security->getUser();
        if( !$user ) {
            return false;
        }
        if( $entity->getUser() && $entity->getUser()->getId() == $user->getId() ) {
            return true;
        }
        if( $entity->getSubmitter() && $entity->getSubmitter()->getId() == $user->getId() ) {
            return true;
        }
        return false;
    }

    //one call summary used by the request page banner and the admin summary report
    public function getBalanceSummary( $user, $year=null ) {
        if( !$year ) {
            $year = (int)date('Y');
        }
        $year = (int)$year;

        $accrued = $this->getAccruedHours($user, $year);
        $carryOver = $this->getCarryOverHours($user, $year);
        $available = $accrued + $carryOver;
        $usedPaid = $this->getUsedHours($user, $year, 'paid');
        $remainingPaid = $available - $usedPaid;
        $unpaidUsed = $this->getUnpaidUsedHours($user, $year);
        $unpaidTotal = $this->getUnpaidHoursPerYear();
        $unpaidRemaining = $unpaidTotal - $unpaidUsed;
        if( $unpaidRemaining < 0 ) {
            $unpaidRemaining = 0;
        }

        return array(
            'year' => $year,
            'accrued' => $accrued,
            'accruedMonths' => $this->getAccruedMonths($user, $year),
            'carryOver' => $carryOver,
            'available' => $available,
            'usedPaid' => $usedPaid,
            'remainingPaid' => $remainingPaid,
            'statutoryCap' => $this->getStatutoryCapHours(),
            'annualCap' => $this->getAnnualCapHours(),
            'monthlyRate' => $this->getMonthlyAccrualHours(),
            'earnedHours' => $this->getEarnedHours(),
            'workedHours' => $this->getWorkedHours(),
            'unpaidTotal' => $unpaidTotal,
            'unpaidUsed' => $unpaidUsed,
            'unpaidRemaining' => $unpaidRemaining,
            'benefitsGuideUrl' => $this->getBenefitsGuideUrl(),
        );
    }

}
