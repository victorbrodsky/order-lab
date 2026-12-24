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

namespace App\VacReqBundle\Entity;

use Doctrine\ORM\Mapping as ORM;

//One datetime-range period (measured in hours) of a protected time off request.
#[ORM\Table(name: 'vacreq_protected_period')]
#[ORM\Entity]
class VacReqProtectedPeriod
{

    #[ORM\Id]
    #[ORM\Column(type: 'integer')]
    #[ORM\GeneratedValue(strategy: 'SEQUENCE')]
    private $id;

    #[ORM\JoinColumn(name: 'request_id', referencedColumnName: 'id', nullable: true, onDelete: 'CASCADE')]
    #[ORM\ManyToOne(targetEntity: 'VacReqProtectedTimeOff', inversedBy: 'periods')]
    private $request;

    #[ORM\Column(type: 'date', nullable: true)]
    private $startDate;

    //HH:MM
    #[ORM\Column(type: 'string', nullable: true)]
    private $startTime;

    #[ORM\Column(type: 'date', nullable: true)]
    private $endDate;

    //HH:MM
    #[ORM\Column(type: 'string', nullable: true)]
    private $endTime;

    //decimal(6,2); computed server side from start/end
    #[ORM\Column(type: 'decimal', precision: 6, scale: 2, nullable: true)]
    private $quantityHours;


    /**
     * @return mixed
     */
    public function getId()
    {
        return $this->id;
    }

    /**
     * @param mixed $id
     */
    public function setId($id)
    {
        $this->id = $id;
    }

    /**
     * @return VacReqProtectedTimeOff
     */
    public function getRequest()
    {
        return $this->request;
    }

    /**
     * @param mixed $request
     */
    public function setRequest($request)
    {
        $this->request = $request;
    }

    /**
     * @return \DateTime
     */
    public function getStartDate()
    {
        return $this->startDate;
    }

    /**
     * @param \DateTime $startDate
     */
    public function setStartDate($startDate)
    {
        $this->startDate = $startDate;
    }

    /**
     * @return string
     */
    public function getStartTime()
    {
        return $this->startTime;
    }

    /**
     * @param string $startTime
     */
    public function setStartTime($startTime)
    {
        $this->startTime = $startTime;
    }

    /**
     * @return \DateTime
     */
    public function getEndDate()
    {
        return $this->endDate;
    }

    /**
     * @param \DateTime $endDate
     */
    public function setEndDate($endDate)
    {
        $this->endDate = $endDate;
    }

    /**
     * @return string
     */
    public function getEndTime()
    {
        return $this->endTime;
    }

    /**
     * @param string $endTime
     */
    public function setEndTime($endTime)
    {
        $this->endTime = $endTime;
    }

    /**
     * @return mixed
     */
    public function getQuantityHours()
    {
        return $this->quantityHours;
    }

    /**
     * @param mixed $quantityHours
     */
    public function setQuantityHours($quantityHours)
    {
        $this->quantityHours = $quantityHours;
    }

    public function getStartDateTime()
    {
        if( !$this->getStartDate() ) {
            return null;
        }
        $time = $this->getStartTime();
        if( !$time ) {
            $time = "00:00";
        }
        return new \DateTime($this->getStartDate()->format('Y-m-d')." ".$time);
    }

    public function getEndDateTime()
    {
        if( !$this->getEndDate() ) {
            return null;
        }
        $time = $this->getEndTime();
        if( !$time ) {
            $time = "23:59";
        }
        return new \DateTime($this->getEndDate()->format('Y-m-d')." ".$time);
    }

    //recompute quantityHours from start/end datetime range (server side; do not trust the JS filled value)
    public function recalculateQuantityHours()
    {
        $startDateTime = $this->getStartDateTime();
        $endDateTime = $this->getEndDateTime();
        if( !$startDateTime || !$endDateTime ) {
            $this->setQuantityHours(null);
            return null;
        }
        $hours = ($endDateTime->getTimestamp() - $startDateTime->getTimestamp()) / 3600;
        $hours = round($hours, 2);
        $this->setQuantityHours($hours);
        return $hours;
    }

    public function isValidPeriod()
    {
        $startDateTime = $this->getStartDateTime();
        $endDateTime = $this->getEndDateTime();
        if( !$startDateTime || !$endDateTime ) {
            return false;
        }
        if( $endDateTime <= $startDateTime ) {
            return false;
        }
        return true;
    }

    public function __toString()
    {
        $res = "From ".$this->getStartDateTime()->format('m/d/Y H:i').
            " to ".$this->getEndDateTime()->format('m/d/Y H:i').
            " (".$this->getQuantityHours()." hours)";
        return $res;
    }

}
