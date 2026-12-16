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

/**
 * Created by PhpStorm.
 * User: DevServer
 * Date: 8/20/15
 * Time: 4:21 PM
 */

namespace App\FellAppBundle\Util;



use App\FellAppBundle\Entity\GlobalFellowshipSpecialty;
use App\FellAppBundle\Entity\HubConfig;
use App\FellAppBundle\Entity\VisaStatus; //process.py script: replaced namespace by ::class: added use line for classname=VisaStatus


use App\UserdirectoryBundle\Entity\FormNode;
use App\UserdirectoryBundle\Entity\Logger; //process.py script: replaced namespace by ::class: added use line for classname=Logger


use App\UserdirectoryBundle\Entity\FellowshipSubspecialty; //process.py script: replaced namespace by ::class: added use line for classname=FellowshipSubspecialty


use App\UserdirectoryBundle\Entity\Institution; //process.py script: replaced namespace by ::class: added use line for classname=Institution


use App\UserdirectoryBundle\Entity\EmploymentType; //process.py script: replaced namespace by ::class: added use line for classname=EmploymentType


use App\UserdirectoryBundle\Entity\LocationTypeList; //process.py script: replaced namespace by ::class: added use line for classname=LocationTypeList


use App\UserdirectoryBundle\Entity\PermissionList;
use App\UserdirectoryBundle\Entity\TrainingTypeList; //process.py script: replaced namespace by ::class: added use line for classname=TrainingTypeList


use App\UserdirectoryBundle\Entity\SiteList; //process.py script: replaced namespace by ::class: added use line for classname=SiteList
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\ORM\EntityNotFoundException;
use App\FellAppBundle\Entity\DataFile;
use App\FellAppBundle\Entity\Interview;
use App\UserdirectoryBundle\Entity\AccessRequest;
use App\UserdirectoryBundle\Entity\BoardCertification;
use App\UserdirectoryBundle\Entity\Citizenship;
use App\UserdirectoryBundle\Entity\Document;
use App\UserdirectoryBundle\Entity\EmploymentStatus;
use App\UserdirectoryBundle\Entity\Examination;
use App\FellAppBundle\Entity\FellowshipApplication;
use App\UserdirectoryBundle\Entity\GeoLocation;
use App\UserdirectoryBundle\Entity\JobTitleList;
use App\UserdirectoryBundle\Entity\Location;
use App\FellAppBundle\Entity\Reference;
use App\UserdirectoryBundle\Entity\Roles;
use App\UserdirectoryBundle\Entity\StateLicense;
use App\UserdirectoryBundle\Entity\Training;
use App\UserdirectoryBundle\Entity\User;
use App\UserdirectoryBundle\Form\DataTransformer\GenericTreeTransformer;
use App\UserdirectoryBundle\Util\EmailUtil;
use App\UserdirectoryBundle\Util\UserUtil;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Symfony\Component\Filesystem\Exception\IOException;
use Symfony\Component\Form\Extension\Core\DataTransformer\DateTimeToStringTransformer;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

use Box\Spout\Common\Entity\Style\Border;
use Box\Spout\Common\Entity\Style\Color;
use Box\Spout\Writer\Common\Creator\Style\StyleBuilder;
use Box\Spout\Writer\Common\Creator\Style\BorderBuilder;
use Box\Spout\Writer\Common\Creator\WriterEntityFactory;
use Symfony\Bundle\SecurityBundle\Security;
use Twig\Environment;


class FellAppUtil {

    protected $em;
    protected $container;
    protected $security;
    protected $systemEmail;
    protected $twig;

    public function __construct( EntityManagerInterface $em, ContainerInterface $container, Security $security, Environment $twig ) {
        $this->em = $em;
        $this->container = $container;
        $this->security = $security;
        $this->twig = $twig;
    }

    //check for active access requests
    public function getActiveAccessReq() {
        if( !$this->security->isGranted('ROLE_FELLAPP_COORDINATOR') ) {
            //exit('not granted ROLE_FELLAPP_COORDINATOR ???!!!'); //testing
            return null;
        } else {
            //exit('granted ROLE_FELLAPP_COORDINATOR !!!'); //testing
        }
        $userSecUtil = $this->container->get('user_security_utility');
        $accessreqs = $userSecUtil->getUserAccessRequestsByStatus($this->container->getParameter('fellapp.sitename'),AccessRequest::STATUS_ACTIVE);
        return $accessreqs;
    }


    //$fellSubspecArg: single fellowshipSubspecialty id or array of fellowshipSubspecialty ids
    //$year can be multiple dates "2019,2020,2021..."
    //$status might be interviewee, priority, priorityinterviewee
    public function getFellAppByStatusAndYear($status,$fellSubspecArg,$year=null,$interviewer=null,$hasRank=false) {

        //echo "year=$year<br>";
        $repository = $this->em->getRepository(FellowshipApplication::class);
        $dql =  $repository->createQueryBuilder("fellapp");
        $dql->select('fellapp');
        $dql->leftJoin("fellapp.appStatus", "appStatus");

        if( $status ) {
//            if (strpos((string)$status, "-") !== false) {
//                //Case: interviewee-not
//                $statusArr = explode("-", $status);
//                $statusStr = $statusArr[0];
//                $statusNot = $statusArr[1];
//                if ($statusNot && $statusNot == 'not') {
//                    //'interviewee-not' is dummy status which is all statuses but not interviewee
//                    //echo "### select status != $statusStr <br>";
//                    $dql->where("appStatus.name != '" . $statusStr . "'");
//                }
//            }
//            if( (string)$status == 'has-rank' ) {
//                //Case: interviewed
//                //fellapp->interviews (Interview) (find by interviewer)->totalRank
//                //Select it later below in if( $interviewer )
//            }
//            else {
//                //Case: interviewee
//                //echo "### select status = $status <br>";
//                $dql->where("appStatus.name = '" . $status . "'");
//            }
            $dql->where("appStatus.name = '" . $status . "'");
        }

        //dump($fellSubspecArg);
        //exit('111');
        if( $fellSubspecArg ) {
            if( $this->isHubServer() ) {
                $dql->leftJoin("fellapp.globalFellowshipSpecialty","fellowshipSubspecialty");
            } else {
                $dql->leftJoin("fellapp.fellowshipSubspecialty","fellowshipSubspecialty");
            }
            if( is_array($fellSubspecArg) ) {
                $felltypeArr = array();
                foreach( $fellSubspecArg as $fellowshipTypeID => $fellowshipTypeName ) {
                    $felltypeArr[] = "fellowshipSubspecialty.id = ".$fellowshipTypeID;
                }
                $dql->andWhere( implode(" OR ", $felltypeArr) );
            } else {
                $dql->andWhere("fellowshipSubspecialty.id=".$fellSubspecArg);
            }
        }

        if( $year ) {
            if( strpos((string)$year, "," ) !== false) {
                //multiple years
                $yearArr = explode(",",$year);
                $criterions = array();
                foreach($yearArr as $singleYear) {
                    //$bottomDate = $singleYear."-01-01";
                    //$topDate = $singleYear."-12-31";
                    //echo "old: bottomDate=$bottomDate, topDate=$topDate <br>";
                    $startEndDates = $this->getAcademicYearStartEndDates($singleYear);
                    $bottomDate = $startEndDates['startDate'];
                    $topDate = $startEndDates['endDate'];
                    //echo "new: bottomDate=$bottomDate, topDate=$topDate <br>";
                    $criterions[] = "("."fellapp.startDate BETWEEN '" . $bottomDate . "'" . " AND " . "'" . $topDate . "'".")";
                }
                $criterionStr = implode(" OR ",$criterions);
                $dql->andWhere($criterionStr);
            } else {
                //single year
                //$bottomDate = $year."-01-01";
                //$topDate = $year."-12-31";
                //echo "old: bottomDate=$bottomDate, topDate=$topDate <br>";
                $startEndDates = $this->getAcademicYearStartEndDates($year);
                $bottomDate = $startEndDates['startDate'];
                $topDate = $startEndDates['endDate'];
                //echo "new: bottomDate=$bottomDate, topDate=$topDate <br>";
                $dql->andWhere("fellapp.startDate BETWEEN '" . $bottomDate . "'" . " AND " . "'" . $topDate . "'");
            }
        }

        if( $interviewer ) {
            $dql->leftJoin("fellapp.interviews", "interviews");
            $dql->leftJoin("interviews.interviewer", "interviewer");
            $dql->andWhere("interviewer.id=".$interviewer->getId());

            //if( (string)$status == 'has-rank' ) {
            if( $hasRank ) {
                //fellapp->interviews (Interview) (find by interviewer)->totalRank
                $dql->andWhere("interviews.totalRank IS NOT NULL");
            }

        }

        $dql->orderBy("fellapp.id","ASC");

        //echo "dql=".$dql."<br>";

        $query = $dql->getQuery();
        $applicants = $query->getResult();

        if( 0 ) {
            //if( str_contains($status, 'interviewee') ) {
                echo "$status applicants count=" . count($applicants) . "<br>";
                foreach ($applicants as $fellapp) {
                    if ($fellapp->getStartDate()) {
                        echo
                            "ID " . $fellapp->getId() .
                            "; startDate=" . $fellapp->getStartDate()->format('Y-m-d') .
                            "; status=" . $fellapp->getAppStatus()->getName() .
                            "; type=" . $fellapp->getFellowshipSubspecialty() .
                            "; interviewer=$interviewer"
                            . "<br>";
                    }
                }
            //}
        }

        return $applicants;
    }
    
    //Get Application season start dates based
    // on the current year and fellapp application season start/end dates: if current year 2025, return start date 2027-04-01
    //$yearOffset: 0=>current year, -1=>previous year, +1=>next year
    //return format: Y-m-d
    public function getAcademicYearStartEndDates( $currentYear, $asDateTimeObject=false, $yearOffset=null ) {
        
        $userServiceUtil = $this->container->get('user_service_utility');

        //echo "currentYear=[".$currentYear."]<br>";

        //1) get start/end dates from fellapp site settings
        $startEndDates = $userServiceUtil->getAcademicYearStartEndDates($currentYear,$asDateTimeObject,$yearOffset,'fellapp','fellappAcademicYearStart','fellappAcademicYearEnd');
        
        $startDate = $startEndDates['startDate'];
        $endDate = $startEndDates['endDate'];

        //echo "1 startDate=[".$startDate."]<br>";
        //echo "1 endDate=[".$endDate."]<br>";

        if( $startDate == NULL || $startDate == '' || $endDate == NULL || $endDate == '' ) {
            //2) get start/end dates from default site settings
            //echo "get start/end dates from default site settings<br>";
            $startEndDates = $userServiceUtil->getAcademicYearStartEndDates($currentYear,$asDateTimeObject,$yearOffset);

            if( $startDate == NULL || $startDate == '' ) {
                $startDate = $startEndDates['startDate'];
            }

            if( $endDate == NULL || $endDate == '' ) {
                $endDate = $startEndDates['endDate'];
            }

            //echo "2 startDate=[".$startDate."]<br>";
            //echo "2 endDate=[".$endDate."]<br>";
            if( $startDate == NULL || $startDate == '' || $endDate == NULL || $endDate == '' ) {

                if( !$currentYear ) {
                    $currentYear = intval(date("Y"));
                }

                //3) If still missing, set to the default value to April 1st
                //echo "If still missing, set to the default value to April 1st<br>";
                if( $startDate == NULL || $startDate == '' ) {
                    if( $asDateTimeObject ) {
                        $startDate = new \DateTime($currentYear."-07-01");
                    } else {
                        $startDate = $currentYear."-07-01";
                    }

                }

                //3) If still missing, set to the default value to March 31
                if( $endDate == NULL || $endDate == '' ) {
                    if( $asDateTimeObject ) {
                        //$endDate = new \DateTime($currentYear . "-03-31");
                        $endDate = new \DateTime( ($currentYear + 1) . "-06-30");
                    } else {
                        $endDate = ($currentYear + 1) . "-06-30";
                    }
                }
            }
        }

        //echo "3 startDate=[".$startDate."]<br>";
        //echo "3 endDate=[".$endDate."]<br>";

        return array(
            'startDate'=> $startDate,
            'endDate'=> $endDate,
        );
    }
    //Get Application season year
    //Get default academic year (if 2021 it means 2021-2022 academic year) according to the academicYearStart in the site settings
    public function getDefaultAcademicStartYear() {

        $userServiceUtil = $this->container->get('user_service_utility');
        $currentYear = $userServiceUtil->getDefaultAcademicStartYear('fellapp','fellappAcademicYearStart');

        //echo "currentYear=".$currentYear."<br>";

        if( !$currentYear ) {
            $currentYear = $userServiceUtil->getDefaultAcademicStartYear();
        }

        if( !$currentYear ) {
            $currentYear = intval(date("Y"));
        }

        return $currentYear;
    }
    //$fellowshipTypes[id] = name;
    public function getAcademicStartYearByFellowships( $fellowshipTypes=NULL ) {
        $userServiceUtil = $this->container->get('user_service_utility');
        $currentYear = $this->getDefaultAcademicStartYear();
        //echo "currentYear=$currentYear"."<br>"; //testing
        $startDates = array();
        foreach($fellowshipTypes as $fellowshipId=>$fellowshipName) {
            $fellowshipType = $this->em->getRepository(FellowshipSubspecialty::class)->find($fellowshipId);
            $startDate = $fellowshipType->getSeasonYearStart();
            if( $startDate ) {
                //echo $fellowshipName.": startDate=".$startDate->format('d-m-Y')."<br>";
                $startYear = $userServiceUtil->getAcademicStartYear($startDate);
                $startDates[] = $startYear;
            } else {
                //echo $fellowshipName.": startDate=NULL"."<br>";
                $startDates[] = $currentYear;
            }
        }
//        $startDates[] = '2019';
//        $startDates[] = '2020';
//        $startDates[] = '2021';

        $startDates = array_unique($startDates);
        //dump($startDates);exit('111');

        return $startDates;
    }

    //Get specific fellowship type start/end dates or default
    public function getAcademicStartYearByFellowship( $fellowshipType ) {
        if( !$fellowshipType ) {
            return null;
        }

        //1) get fellowship start/end dates
        $startDate = $fellowshipType->getSeasonYearStart();
        $endDate = $fellowshipType->getSeasonYearEnd();

        //$currentYear = $this->getDefaultAcademicStartYear();
        //$currentYear, $asDateTimeObject=false, $yearOffset=null
        $startEndDates = $this->getAcademicYearStartEndDates(null);

        if( $startDate == NULL || $startDate == '' ) {
            $startDate = $startEndDates['startDate'];
        }

        if( $endDate == NULL || $endDate == '' ) {
            $endDate = $startEndDates['endDate'];
        }

        return array(
            'startDate' => $startDate,
            'endDate' => $endDate,
        );
    }

//    public function getFellAppByUserAndStatusAndYear($subjectUser, $status,$fellSubspecId,$year=null) {
//
//        $repository = $this->em->getRepository('AppFellAppBundle:FellowshipApplication');
//        $dql =  $repository->createQueryBuilder("fellapp");
//        $dql->select('fellapp');
//        $dql->leftJoin("fellapp.appStatus", "appStatus");
//        $dql->where("appStatus.name = '" . $status . "'");
//
//        if( $fellSubspecId ) {
//            $dql->leftJoin("fellapp.fellowshipSubspecialty","fellowshipSubspecialty");
//            $dql->andWhere("fellowshipSubspecialty.id=".$fellSubspecId);
//        }
//
//        if( $year ) {
//            $bottomDate = "01-01-".$year;
//            $topDate = "12-31-".$year;
//            $dql->andWhere("fellapp.startDate BETWEEN '" . $bottomDate . "'" . " AND " . "'" . $topDate . "'" );
//        }
//
//        if( $subjectUser ) {
//            $dql->leftJoin("fellapp.interviews", "interviews");
//            $dql->andWhere("interviews.interviewer=".$subjectUser);
//        }
//
//        $query = $this->em->createQuery($dql);
//        $applicants = $query->getResult();
//
//        return $applicants;
//    }

    //get fellowship types based on the user roles
    public function getFellowshipTypesByUser( $user ) {
        $em = $this->em;
        $userSecUtil = $this->container->get('user_security_utility');

        if( $userSecUtil->hasGlobalUserRole( "ROLE_FELLAPP_ADMIN", $user ) ) {
            //echo "get fellowshipSubspecialty by ROLE_FELLAPP_ADMIN <br>";
            //return $this->getFellowshipTypesByInstitution(false);
            return $this->getValidFellowshipTypes(false);
        }

        //echo "get fellowshipSubspecialty by user's roles <br>";
        $filterTypes = array();
        //$filterTypeIds = array();

        foreach( $user->getRoles() as $rolename ) {
            $roleObject = $em->getRepository(Roles::class)->findOneByName($rolename);
            if( $roleObject ) {
                $fellowshipSubspecialty = $roleObject->getFellowshipSubspecialty();
                if( $fellowshipSubspecialty ) {
                    $filterTypes[$fellowshipSubspecialty->getId()] = $fellowshipSubspecialty->getName();
                }
            }
        }

//        if( count($filterTypes) > 1 ) {
//            $filterTypes[implode(";",$filterTypeIds)] = "ALL";
//        }

        //$filterTypes = array_reverse($filterTypes);

        return $filterTypes;
    }

    //get all fellowship application types (with WCMC Pathology) using role
    public function getFellowshipTypesByInstitution( $asEntities=false ) {
        $em = $this->em;

        $mapper = array(
            'prefix' => 'App',
            'bundleName' => 'UserdirectoryBundle',
            'className' => 'Institution',
            'fullClassName' => "App\\UserdirectoryBundle\\Entity\\Institution",
            'entityNamespace' => "App\\UserdirectoryBundle\\Entity"
        );

        //process.py script: replaced namespace by ::class: ['AppUserdirectoryBundle:Institution'] by [Institution::class]
        $wcmc = $em->getRepository(Institution::class)->findOneByAbbreviation("WCM");
        //exit("wcm=".$wcmc);
        //process.py script: replaced namespace by ::class: ['AppUserdirectoryBundle:Institution'] by [Institution::class]
        $pathology = $em->getRepository(Institution::class)->findByChildnameAndParent(
            "Pathology and Laboratory Medicine",
            $wcmc,
            $mapper
        );

        //get list of fellowship type with extra "ALL"
        $repository = $em->getRepository(FellowshipSubspecialty::class);
        $dql = $repository->createQueryBuilder('list');
        $dql->leftJoin("list.institution","institution");
        $dql->where("institution.id = ".$pathology->getId());
        $dql->orderBy("list.orderinlist","ASC");

        $query = $dql->getQuery();

        $fellTypes = $query->getResult();
        //echo "fellTypes count=".count($fellTypes)."<br>";

        if( $asEntities ) {
            return $fellTypes;
        }

        //add statuses
        $filterType = array();
        foreach( $fellTypes as $type ) {
            //echo "type: id=".$type->getId().", name=".$type->getName()."<br>";
            $filterType[$type->getId()] = $type->getName();
        }

        return $filterType;
    }
    //get all fellowship application types with given institution name i.e. WCM and fellowship type name
    //$institution - WCM or WASHU
    //$fellowshipName - Genitourinary pathology
    public function getFellowshipTypesByFellowshipNameInstitutionName( $fellowshipName, $institution=null ) {
        $em = $this->em;

        //get list of fellowship type with extra "ALL"
        $repository = $em->getRepository(FellowshipSubspecialty::class);
        $dql = $repository->createQueryBuilder('list');
        $dql->where("list.name = :fellowshipName");
        if( $institution ) {
            $dql->leftJoin("list.institution","institution");
            $dql->andWhere("institution.id = " . $institution->getId());
        }
        $dql->orderBy("list.orderinlist","ASC");

        $query = $dql->getQuery();

        $query->setParameter('fellowshipName', trim($fellowshipName));

        $fellTypes = $query->getResult();
        //echo "fellTypes count=".count($fellTypes)."<br>";

        return $fellTypes;
    }
    //get all fellowship application types (default, user-added)
    //Default $showOption=true will show only where $showOption checkbox is checked (showOption is set to true)
    //Default $showOption=null will ignore showOption
    public function getValidFellowshipTypes( $asEntities=false, $showOption=null ) {
        $em = $this->em;

        //get list of fellowship type with extra "ALL"
        $repository = $em->getRepository(FellowshipSubspecialty::class);
        $dql = $repository->createQueryBuilder('list');
        $dql->where("list.type = :typedef OR list.type = :typeadd");

        $parameters = array(
            'typedef' => 'default',
            'typeadd' => 'user-added'
        );

        if( $showOption !== null ) {
            $dql->andWhere("list.showOption = :showOption OR list.showOption IS NULL"); //show checked or null
            $parameters['showOption'] = $showOption;
        }

        //$dql->orderBy("list.orderinlist","ASC"); //order by orderinlist
        $dql->orderBy("list.name","ASC"); //order alphabetically

        $query = $dql->getQuery();

//        $query->setParameters( array(
//            'typedef' => 'default',
//            'typeadd' => 'user-added',
//            'showOption' => $showOption
//        ));
        foreach ($parameters as $__setParamKey => $__setParamValue) {
            $query->setParameter($__setParamKey, $__setParamValue);
        }


        $fellTypes = $query->getResult();
        //echo "getValidFellowshipTypes: fellTypes count=".count($fellTypes)."<br>";

        if( $asEntities ) {
            return $fellTypes;
        }

        //add statuses
        $filterType = array();
        foreach( $fellTypes as $type ) {
            //echo "type: id=".$type->getId().", name=".$type->getName()."<br>";
            $filterType[$type->getId()] = $type->getName();
        }

        return $filterType;
    }
    //get all global fellowship application types.
    // Original - $asEntities=false (default as array) -> default as select2, if entity set $asArray=false
    //Default $showOption=null will ignore showOption
    public function getGlobalFellowshipTypesByInstitution(
        $institution=null,
        $asArray='select2',
        $showOption=null
    ) {
        $em = $this->em;
        //get list of fellowship type with extra "ALL"
        $repository = $em->getRepository(GlobalFellowshipSpecialty::class);
        $dql = $repository->createQueryBuilder('list');
        $dql->leftJoin("list.institution","institution");
        //$dql->orderBy("list.orderinlist","ASC");
        $dql->orderBy("list.name","ASC");

        $parameters = [];

        $filtered = true;
        if( $filtered ) {
            $dql->andWhere("list.type = :typedef OR list.type = :typeadd");
            $parameters['typedef'] = 'default';
            $parameters['typeadd'] = 'user-added';
        }

        if( $showOption !== null ) {
            $dql->andWhere("list.showOption = :showOption OR list.showOption IS NULL");

            //plus select only if the parent institution's showOptionFellApp is set to true or null
            $dql->andWhere("institution.showOptionFellApp = :showOption OR institution.showOptionFellApp IS NULL");

            $parameters['showOption'] = $showOption;
        }

        if( $institution ) {
            //echo "institution=$institution, ID=".$institution->getId()."<br>";
            //$dql->where("institution.id = ".$pathology->getId());
            $dql->andWhere("institution.id = :institution");

//            if( $showOption !== null ) {
//                $dql->andWhere("institution.showOptionFellApp = :showOption OR institution.showOptionFellApp IS NULL");
//                $parameters['showOption'] = $showOption;
//            }

            $parameters['institution'] = $institution;
        }

        $query = $dql->getQuery();

        if( $parameters && count($parameters) > 0 ) {
            foreach ($parameters as $__setParamKey => $__setParamValue) {
                $query->setParameter($__setParamKey, $__setParamValue);
            }

        }

        $fellTypes = $query->getResult();
        //echo "getGlobalFellowshipTypesByInstitution: fellTypes count=".count($fellTypes)."<br>";

        //exit('111');

        if( !$asArray ) {
            //echo "getGlobalFellowshipTypesByInstitution: as entity fellTypes count=".count($fellTypes)."<br>";
            return $fellTypes;
        }

        //add statuses
        //echo "getGlobalFellowshipTypesByInstitution: before foreach fellTypes count=".count($fellTypes)."<br>";
        $resultfilterTypes = array();
        foreach( $fellTypes as $type ) {
            //echo "type: id=".$type->getId().", name=".$type->getName()."<br>";
            //$filterType[$type->getId()] = $type->getName();
            $expectedDegree = $type->getExpectedDegree();
            $expectedDegreeFlag = false;
            if( $expectedDegree && $expectedDegree == 'PhD' ) {
                $expectedDegreeFlag = true;
            }

            $noticeAttachmentText = $type->getNoticeAttachment();
            if( $noticeAttachmentText ) {
                $noticeAttachmentText = htmlspecialchars($noticeAttachmentText, ENT_QUOTES, 'UTF-8');
            }

            $screeningMessage = $type->getScreeningMessage();
            if( $screeningMessage ) {
                $screeningMessage = htmlspecialchars($screeningMessage, ENT_QUOTES, 'UTF-8');
            }
            if( !$screeningMessage ) {
                //$screeningMessage = "Based on your answers you are not eligible to apply to the selected program";
                $screeningMessage = "Based on your answers you are not eligible to apply to the ".$type->getNameInstitution()." program";
            }

//            $expectedanswer = $type->getTextAttribute();
//            if( !$expectedanswer ) {
//                $expectedanswer = null;
//            }

            if( $asArray && $asArray === 'select2' ) {
                $resultfilterTypes[] = array(
                    'id' => $type->getId(),
                    'text' => $type->getNameInstitution() . "",
                    'screeningquestions' => $type->getScreeningQuestions(),
                    'expecteddegree' => $expectedDegreeFlag,
                    'noticeattachment' => $noticeAttachmentText,
                    //'noticeattachment' => "Completing this section is optional and should not affect your application. It can help us select appropriate interviewers and focus discussions on the accomplishments you highlight here.",
                    'screeningmessage' => $screeningMessage,
                    //'expectedanswer' => $expectedanswer,
                );
                //echo "111111 <br>";
            } elseif ( $asArray && $asArray === 'id-text' ) {
                $resultfilterTypes[$type->getId()] = $type->getNameInstitution()."";
                //echo "222222: id=".$type->getId().", name".$type->getNameInstitution()." => ".count($resultfilterTypes)." <br>";
            } else {
                //exit('logical error: result is not array');
            }
        }
        //echo "getGlobalFellowshipTypesByInstitution: return fellTypes count=".count($resultfilterTypes)."<br>";
        //exit('222');
        return $resultfilterTypes;
    }

    public function hasExpectedDegree( $fellapp ) {
        $expectedDegreeFlag = false;
        if( !$fellapp ) {
            return $expectedDegreeFlag;
        }
        $fellappSpecialty = $this->getFellowshipSpecialtyByServer($fellapp);
        if( !$fellappSpecialty ) {
            return $expectedDegreeFlag;
        }
        $expectedDegree = $fellappSpecialty->getExpectedDegree();
        if( $expectedDegree && $expectedDegree == 'PhD' ) {
            $expectedDegreeFlag = true;
        }
        //$expectedDegreeFlag = true;//testing
        return $expectedDegreeFlag;
    }

    //Get all global fellowship types (getGlobalFellowshipTypesByInstitution) =>
    //get all associated institution
    //Default $showOption=null will ignore showOption
    public function getFellowshipInstitutions( $institutionId=null, $showOptionFellApp=null ) {
        $repository = $this->em->getRepository(GlobalFellowshipSpecialty::class);
        $dql = $repository->createQueryBuilder('list')
            ->select('institution.id') // fetch only institution
            ->leftJoin('list.institution', 'institution')
            //->orderBy('list.orderinlist', 'ASC')
            //->distinct()
            //->where("list.type = :typedef OR list.type = :typeadd")
            ->groupBy('institution.id')
        ;

        $parameters = [];

        $filtered = true;
        if( $filtered ) {
            $dql->andWhere("list.type = :typedef OR list.type = :typeadd");
            $parameters['typedef'] = 'default';
            $parameters['typeadd'] = 'user-added';
        }

//        if( $showOption !== null ) {
//            //echo 'getFellowshipInstitutions: $showOption='.$showOption.'<br>';
//            //$dql->andWhere("list.showOption = :showOption OR list.showOption IS NULL");
//            $dql->andWhere("list.showOptionFellApp = :showOption");
//            $parameters['showOption'] = $showOption;
//        }

        if( $institutionId ) {
            $dql->andWhere('institution.id = :institutionId');
            $parameters['institutionId'] = $institutionId;
        }

        //$dql->select('DISTINCT list, institution');

        $query = $dql->getQuery();

        if( count($parameters) > 0 ) {
            foreach ($parameters as $__setParamKey => $__setParamValue) {
                $query->setParameter($__setParamKey, $__setParamValue);
            }

        }

        $results = $query->getResult();
        $ids = array_map(fn($row) => $row['id'], $results);

        if (empty($ids)) {
            return [];
        }

        $repository = $this->em->getRepository(Institution::class);
        //$institutions = $repository->findBy(['id' => $ids]);
//        $institutions = $repository->findBy([
//            'id' => $ids,
//            'showOptionFellApp' => $showOption,
//        ]);
        $instParameters = array();
        $instDql = $repository->createQueryBuilder('i');
        $instDql->where('i.id IN (:ids)');
        $instParameters['ids'] = $ids;
        if( $showOptionFellApp !== null ) {
            $instDql->andWhere('i.showOptionFellApp = :showOptionFellApp');
            $instParameters['showOptionFellApp'] = $showOptionFellApp;
        }
        $instQuery = $instDql->getQuery();
        if( count($instParameters) > 0 ) {
            foreach ($instParameters as $__setParamKey => $__setParamValue) {
                $instQuery->setParameter($__setParamKey, $__setParamValue);
            }

        }
        $institutions = $instQuery->getResult();

        //dump($institutions);
        //echo '$results='.count($institutions).'<br>';
        //exit('111');

        return $institutions;
    }

    //On local server only one institution with one $apiConnectionKey must exists
    //On HUB server we can multiple institutions with non empty $apiConnectionKey
//    public function getApiConnectionKey() {
//        $logger = $this->container->get('logger');
//        $apiConnectionKey = null;
//        $institutions = $this->getFellowshipInstitutionsWithHash();
//        if( count($institutions) == 1 ) {
//            $apiConnectionKey = $institutions[0]->getApiConnectionKey();
//        } else {
//            $ids = array_map(fn($i) => $i->getId(), $institutions);
//            $idsString = implode(',', $ids);
//            $logger->warning('Error retrieving apiConnectionKey: multiple institutions found with apiConnectionKey, count='
//                . count($institutions) .
//                ', Institution ids='.$idsString
//            );
//            return new JsonResponse([
//                'success' => false,
//                'message' => 'Error retrieving apiConnectionKey: multiple institutions found with apiConnectionKey, count=' . count($institutions)
//            ], 500);
//        }
//        return $apiConnectionKey;
//    }
    public function getFellowshipInstitutionsWithHash() {
        $repo = $this->em->getRepository(Institution::class);
        $institutions = $repo->createQueryBuilder('i')
            //->where('i.apiConnectionKey IS NOT NULL OR i.apiHashConnectionKey IS NOT NULL')
            //->andWhere('i.apiConnectionKey <> :empty OR i.apiHashConnectionKey <> :empty')
            ->where('i.apiHashConnectionKey IS NOT NULL')
            ->andWhere('i.apiHashConnectionKey <> :empty')
            ->setParameter('empty', '')
            ->getQuery()
            ->getResult();
        //echo 'count($institutions)='.count($institutions).'<br>';
        return $institutions;
    }

    public function getFellowshipInstitutionsWithApiKey() {
        $repo = $this->em->getRepository(Institution::class);
        $institutions = $repo->createQueryBuilder('i')
            //->where('i.apiConnectionKey IS NOT NULL OR i.apiHashConnectionKey IS NOT NULL')
            //->andWhere('i.apiConnectionKey <> :empty OR i.apiHashConnectionKey <> :empty')
            ->where('i.apiConnectionKey IS NOT NULL')
            ->andWhere('i.apiConnectionKey <> :empty')
            ->setParameter('empty', '')
            ->getQuery()
            ->getResult();
        //echo 'count($institutions)='.count($institutions).'<br>';
        return $institutions;
    }

    public function getFellowshipSpeciatliesWithApiKey() {
        //0) foreach local FellowshipSubspecialty where apiConnectionKey is set:
        //1) get apiConnectionKey and then get hash => apiHashConnectionKeyLocal of the local specialty
        //2) compare apiHashConnectionKeyLocal with apiHashConnectionKey from remote
        $localSpecialties = $this->em->getRepository(FellowshipSubspecialty::class)
            ->createQueryBuilder('fs')
            //->join('fs.apiHashConnectionKey', 'k')
            //->where('k.name = :name')
            ->where('fs.apiConnectionKey IS NOT NULL')
            ->getQuery()
            ->getResult();
        return $localSpecialties;
    }

    public function findFellowshipSpeciatlyByApiHashKey( $apiHashKey ) {
        $logger = $this->container->get('logger');
        if( !$apiHashKey ) {
            $logger->warning('findFellowshipSpeciatlyByApiHashKey: $apiHashKey is null');
            return null;
        }
        $localSpecialties = $this->getFellowshipSpeciatliesWithApiKey();
        foreach( $localSpecialties as $localSpecialty) {
            $localApiConnectionKey = $localSpecialty->getApiConnectionKey();
            $logger->notice('findFellowshipSpeciatlyByApiHashKey: $localApiConnectionKey='.$localApiConnectionKey);
            if( $localApiConnectionKey ) {
                $localApiConnectionHashKey = hash('sha256', $localApiConnectionKey);
                $logger->notice('findFellowshipSpeciatlyByApiHashKey: compare hash:'.trim($localApiConnectionHashKey).'?='.trim($apiHashKey));
                if ($localApiConnectionHashKey && trim($localApiConnectionHashKey) === trim($apiHashKey)) {
                    $logger->notice('findFellowshipSpeciatlyByApiHashKey: found local specialty='.$localSpecialty->getNameInstitution());
                    return $localSpecialty;
                }
            }
        }
        return null;
    }

    //TODO: replace getFellowshipSubspecialty and getGlobalFellowshipSpecialty where it is possible.
    //Wrapper function to get fellowship specialties according to the Server Network Accessibility and Role
    public function getFellowshipSpecialtyByServer( $fellapp ) {
        if( !$fellapp ) {
            return null;
        }
        //$userSecUtil = $this->container->get('user_security_utility');
        //$serverRole = $userSecUtil->getSiteSettingParameter('authServerNetwork');
        if( $this->isHubServer() ) {
            $fellowshipSpecialty = $fellapp->getGlobalFellowshipSpecialty();
        } else {
            $fellowshipSpecialty = $fellapp->getFellowshipSubspecialty();
        }
        return $fellowshipSpecialty;
    }

    public function isHubServer() {
        $userTenantUtil = $this->container->get('user_tenant_utility');
        return $userTenantUtil->isHubServer();
    }

    public function getFellappParentFormNode() {
        $holderEntity = $this->em->getRepository(FormNode::class)->findOneByName("Fellowship Screening Questions Form");
        if (!$holderEntity) {
            //exit('FormNode not found by "Fellowship Screening Questions"');
            return null;
        }
        $parentFormNode = $this->em->getRepository(FormNode::class)->findOneByName("Fellowship Screening Questions Form");
        return $parentFormNode;
    }
    public function getFellappParentFormNodeId() {
        $parentFormNode = $this->getFellappParentFormNode();
        if( $parentFormNode ) {
            return $parentFormNode->getId();
        }
        return null;
    }
    public function getParentFormNodeBySpecialty( $fellapp ) {
        $parentFormNode = null;
        $fellowshipSpecialty = $this->getFellowshipSpecialtyByServer($fellapp);
        if( $fellowshipSpecialty && method_exists($fellowshipSpecialty, 'getScreeningQuestions') ) {
            if( $fellowshipSpecialty->getScreeningQuestions() ) {
                $parentFormNode = $this->getFellappParentFormNode();
            }
        }
        return $parentFormNode;
    }
    public function getParentFormNodeBySpecialtyId( $fellapp ) {
        $parentFormNodeId = null;
        $parentFormNode = $this->getParentFormNodeBySpecialty($fellapp);
        if( $parentFormNode ) {
            $parentFormNodeId = $parentFormNode->getId();
        }
        return $parentFormNodeId;
    }
    public function getParentFormNodeByExpectedAnswers() {
        $expectedAnswers = null;
        //$parentFormNode = $this->getParentFormNodeBySpecialty($fellapp);
        $parentFormNode = $this->getFellappParentFormNode();
        if( $parentFormNode ) {
            //echo "parentFormNode ID=".$parentFormNode->getId()."<br>";
            $expectedAnswers = $parentFormNode->getTextAttribute();
        }
        return $expectedAnswers;
    }

    // Central place to render Screening Questions HTML for a FellowshipApplication.
    // $request is used when called from controllers (to read cycle), and
    // can be null when called from FellAppController::getShowParameters.
    //replaced by getFellAppFormNodeHtml
    public function getScreeningQuestionsHtml_NOTUSED( $request, $entity ) {

        // Only support FellowshipApplication entities
        if( !$entity || !$entity instanceof FellowshipApplication ) {
            return null;
        }

        // Respect specialty-level screeningQuestions flag and mapping to parent FormNode
        $parentFormNode = $this->getParentFormNodeBySpecialty($entity);
        if( !$parentFormNode ) {
            // Either no specialty or screeningQuestions is false
            return null;
        }

        $formNodeUtil = $this->container->get('user_formnode_utility');
        //$twig = $this->container->get('twig');

        // Determine cycle from request if available; default to a read-only cycle
        $cycle = 'show';
        if( $request && method_exists($request, 'query') ) {
            $reqCycle = $request->query->get('cycle');
            if( $reqCycle ) {
                $cycle = $reqCycle;
            }
        }

        // Collect all real form nodes under the Screening Questions parent
        $formNodes = $formNodeUtil->getRecursionAllFormNodes($parentFormNode, array(), 'real', $cycle);
        if( !$formNodes || count($formNodes) === 0 ) {
            return null;
        }

        // Mapper for retrieving values bound to this FellowshipApplication
        $mapper = array(
            'entityNamespace' => 'App\\FellAppBundle\\Entity',
            'entityName' => 'FellowshipApplication',
            'entityId' => $entity->getId(),
        );

        $htmlParts = array();

        foreach( $formNodes as $formNode ) {

            $formNodeValue = null;
            $receivingEntity = null;

            $complexRes = $formNodeUtil->getFormNodeValueByFormnodeAndReceivingmapper($formNode, $mapper, false, $cycle);
            if( $complexRes ) {
                $formNodeValue = $complexRes['formNodeValue'];
                $receivingEntity = $complexRes['receivingEntity'];
            }

            // Normalize any special wrapper types
            $processedValue = $formNodeUtil->processFormNodeValue($formNode, $receivingEntity, $formNodeValue);

            $formNodeArr = array(
                'formNode' => $formNode,
                'formNodeId' => $formNode->getId(),
                'formNodeHolderEntity' => $parentFormNode,
                'receivingEntity' => $receivingEntity,
                'cycle' => $cycle,
                'formNodeValue' => $processedValue,
                'single' => true,
                'arraySectionCount' => null,
            );

            $htmlParts[] = $this->twig->render('AppUserdirectoryBundle/FormNode/formnode_fields.html.twig', $formNodeArr);
        }

        dump($htmlParts);
        exit("end of getScreeningQuestionsHtml");

        if( count($htmlParts) === 0 ) {
            return null;
        }

        return implode("\n", $htmlParts);
    }
    public function getFellAppFormNodeHtml( $request, $params=null ) {
        $formNodeUtil = $this->container->get('user_formnode_utility');
        $em = $this->em;
        $testing = false;

        if( $request ) {
            $cycle = $request->query->get('cycle');
//            if (false === $this->security->isGranted('ROLE_USER') && $cycle != 'new') {
//                return null;
//            }

            //formnode's holder (MessageCategory)
            $holderNamespace = $request->query->get('holderNamespace');
            $holderName = $request->query->get('holderName');
            $holderId = $request->query->get('holderId');

            //receiving list's entityName (Message)
            $entityNamespace = $request->query->get('entityNamespace'); //"App\\FellAppBundle\\Entity"
            $entityName = $request->query->get('entityName'); //"FellowshipApplication";
            $entityId = $request->query->get('entityId'); //"FellowshipApplication ID";

            //add to url: &testing=true
            $testing = $request->query->get('testing');
//            if ($testing) {
//                $testing = true;
//            }

        }
        if( $params && count($params) > 0 ) {
            $cycle = $params['cycle'];
            $holderNamespace = $params['holderNamespace'];
            $holderName = $params['holderName'];
            $holderId = $params['holderId'];
            $entityNamespace = $params['entityNamespace'];
            $entityName = $params['entityName'];
            $entityId = $params['entityId'];
            $testing = $params['testing'];
        }
        if ($testing) {
            $testing = true;
        }
        //$testing = true;//testing

        if (false === $this->security->isGranted('ROLE_USER') && $cycle != 'new') {
            return null;
        }

        //$logger = $this->container->get('logger');
        //$logger->notice("getFormNodesFieldsFromParentsAction: holderNamespace=$holderNamespace, holderName=$holderName, holderId=$holderId");

        //echo "entityNamespace=".$entityNamespace."<br>";
        //echo "entityName=".$entityName."<br>";
        //echo "entityId=".$entityId."<br>";

        if( !$holderNamespace || !$holderName || !$holderId ) {
            //echo "no holder namespace and name";
            return null;
        }

        $holderFullName = $holderNamespace . "\\" . $holderName;
        $formNodeHolderEntity = $em->getRepository($holderFullName)->find($holderId);
        if( !$formNodeHolderEntity ) {
            throw new \Exception( 'Entity not found: holderFullName='.$holderFullName.'; holderId='.$holderId );
        }
        //$logger->notice("getFormNodesFieldsFromParentsAction: holderFullName=$holderFullName: formNodeHolderEntity ID=".$formNodeHolderEntity->getId());
        //$logger->notice("getFormNodesFieldsFromParentsAction: formNodeHolderEntity->getName()=".$formNodeHolderEntity->getName().", formNodeHolderEntity->getId()=".$formNodeHolderEntity->getId());

        $formNodeHolderId = $formNodeHolderEntity->getId();
        $resArr = array();

        if( $testing ) {
            echo "cycle=" . $cycle . "<br>";
        }

        //Testing: create dummy MessageCategory
        //"Fellowship Screening Questions"
        //TODO: pass parent $formNode to this function
        $formNode = $em->getRepository(FormNode::class)->findOneByName("Fellowship Screening Questions Form");
        if( !$formNode ) {
            exit('FormNode not found by "Fellowship Screening Questions"');
        }
        //echo "formNode=".$formNode->getId()."<br>";
        //$formNodeHolderEntity = new MessageCategory();
        //$formNodeHolderEntity->addFormNode($formNode);
        //$holderForms = array($formNode);
        //$formNodes = array();
        //assume only one form attached to the message category holder
        $formNodes = $formNodeUtil->getRecursionAllFormNodes($formNode,$formNodes=array(),'real',$cycle);
        //dump($formNodes);
        //exit('getFormNodesFieldsFromParentsAction');

        //$formNodes = $formNodeHolderEntity->getFormNodes();
        //get only 'real' fields as $formNodes
        //$formNodes = $formNodeUtil->getAllRealFormNodes($formNodeHolderEntity,$cycle);

        //reverse array to show the fields backwards for show and edit, otherwise the order of submitted form fields is reversed.
        //if( $cycle != "new" ) {
        //test by link (Test: MessageCategory&holderId=70):
        // http://localhost/order/directory/formnode-fields/?holderNamespace=App\OrderformBundle\Entity&holderName=MessageCategory&holderId=70&entityNamespace=App\OrderformBundle\Entity&entityName=Message&entityId=222&cycle=show&testing=true
        //One way to solve it: for show and edit - start calling "formnode-fields" from top to bottom. On show page, this done in opposite way - from bottom to top.
        //for show use reverse array (don't use it for top to bottom combobox  processing)
        //$formNodes = array_reverse($formNodes);
        //}

        foreach( $formNodes as $formNode ) {

            if( $testing ) {
                echo "<br>###################### ".$formNode->getId()." ################<br>";
                echo "############# formNode: holder=" . $formNodeHolderEntity->getName() . "; formnode=" . $formNode->getName() . "; objecttype=" . $formNode->getObjectTypeName() . ":". $formNode->getObjectTypeId() . "<br>";
            }
            //$logger->notice("getFormNodeFieldsAction: formNode->getName()=".$formNode->getName().", formNode->getId()=".$formNode->getId().", formNode->getObjectTypeId()=".$formNode->getObjectTypeId());

            if( $formNode && $formNode->getId() ) {
                $formNodeId = $formNode->getId();
            } else {
                continue;
            }

            if( $formNodeUtil->isFormNodeInArray($formNodeId,$resArr) ) {
                continue;
            }

            if( $testing ) {
                echo "<br>Check formNode: holder=" .
                    $formNodeHolderEntity->getName() . "; formnode=" .
                    $formNode->getName() . "; objecttype=" .
                    $formNode->getObjectTypeName() . ":".
                    $formNode->getObjectTypeId() . "<br>";
            }

            $parentFormNodeId = null;
            $arraySectionCount = null;
            $parentFormNode = $formNode->getParent();

            //find FormNode value by entityNamespace, entityName, entityId
            $formNodeValue = null;
            $receivingEntity = null;
            if( $entityId ) {
                $mapper = array(
                    'entityNamespace' => $entityNamespace,
                    'entityName' => $entityName, //"Message"
                    'entityId' => $entityId,
                );
                $complexRes = $formNodeUtil->getFormNodeValueByFormnodeAndReceivingmapper($formNode,$mapper,false,$cycle,true);
                if( $complexRes ) {
                    $formNodeValue = $complexRes['formNodeValue'];
                    $receivingEntity = $complexRes['receivingEntity'];
                    //echo "complexRes: formNodeValue=$formNodeValue, receivingEntity=$receivingEntity <br>";
                }
            }
            //echo "formNode=".$formNode->getId()."<br>";
            //echo "receivingEntity=".$receivingEntity."<br>";
            if( $testing ) {
                echo "formNodeValue for formNode=".$formNode->getId().":<br>";
                //print "<pre>";
                //print_r($formNodeValue);
                //print "</pre>EOF formNodeValues<br>";
                //dump($formNodeValue);
                //exit();
            }

            if( is_array($formNodeValue) ) {
                if( $testing ) {
                    echo "formNodeValue is array count=" . count($formNodeValue) . "<br>";
                }

                /////////////// TODO: create additional sections when show submitted entry ///////////////
                foreach( $formNodeValue as $formNodeValueArr ) {
                    $formNodeValue = $formNodeValueArr['formNodeValue'];
                    $arraySectionCount = $formNodeValueArr['arraySectionIndex']; //in DB arraySectionCount named as arraySectionIndex

                    if( $testing ) {
                        echo "ArraySection arraySectionCount=" . $arraySectionCount . "<br>";
                    }

//                    if( $arraySectionCount ) {
//                        $formNodeId = $formNodeId.'_'.$arraySectionCount;
//                        if( $parentFormNodeId ) {
//                            $parentFormNodeId = $parentFormNodeId.'_'.$arraySectionCount;
//                        }
//                    }
                    //$formNodeId = $formNodeUtil->getFormNodeIdWithSectionCount($formNodeId,$arraySectionCount);
//                    if( $parentFormNodeId ) {
//                        $newParentFormNodeId = $formNodeUtil->getFormNodeIdWithSectionCount($parentFormNodeId,$arraySectionCount);
//                    }

                    //append prefix to clean array section count: 0_0 => prefix_0_0_prefix
                    $arraySectionCount = $formNodeUtil->gePrefixedtArraySectionCount($arraySectionCount);

                    //insert parent nested sections to resulting from node array
                    $resArr = $this->createParentFormSectionTemplateRecursively($formNodeHolderEntity, $formNode, $resArr, $arraySectionCount, $cycle);

                    //get common (merged) parent section
                    $parentFormNode = $this->getParentFormNodeSection($formNodeHolderEntity,$formNode);

                    if( $parentFormNode ) {
                        $parentFormNodeId = $parentFormNode->getId();
                    }

                    //process userWrapper case
                    $formNodeValue = $formNodeUtil->processFormNodeValue($formNode,$receivingEntity,$formNodeValue);

                    $formNodeArr = array(
                        'formNode' => $formNode,
                        'formNodeId' => $formNodeId,
                        'formNodeHolderEntity' => $formNodeHolderEntity,
                        'receivingEntity' => $receivingEntity,
                        'cycle' => $cycle,
                        'formNodeValue' => $formNodeValue,
                        'single' => 'single',
                        'arraySectionCount' => $arraySectionCount,
                        //'arraySectionIndex' => null
                    );

                    $template = $this->twig->render('AppUserdirectoryBundle/FormNode/formnode_fields.html.twig', $formNodeArr); //->getContent()

                    //form form node array element
                    $newParentFormNodeId = null;
                    if( $parentFormNodeId ) {
                        $newParentFormNodeId = $formNodeUtil->getFormNodeIdWithSectionCount($parentFormNodeId,$arraySectionCount);
                    }
                    
                    $res = array(
                        'formNodeHolderId' => $formNodeHolderId,
                        'parentFormNodeId' => $newParentFormNodeId,
                        'formNodeId' => $formNodeId,
                        'simpleFormNode' => true,
                        'formNodeObjectType' => $formNode->getObjectType() . "",
                        'formNodeValue' => $formNodeValue,
                        'formNodeHtml' => $template,
                        'arraySectionCount' => $arraySectionCount
                        //'parentFormnodeHolderId' => $parentFormnodeHolderId, //parent messageCategory Id
                        //'idBreadcrumbsArr' => $idBreadcrumbsArr    //implode("=>",$idBreadcrumbsArr)
                    );
                    
                    $resArr[] = $res;
                }
                /////////////// EOF create additional sections ///////////////

            } else {

                //////////////// Regular form node /////////////////////
                //echo "formNodeValue is regular formNodeValue=" . $formNodeValue . "<br>";
                if( $testing ) {
                    echo "formNodeValue is regular formNodeValue=" . $formNodeValue . "<br>";
                }

                if( $parentFormNode ) {

                    //get array section count i.e. 0-1
                    $arraySectionCount = $formNodeUtil->getArraySectionCount($parentFormNode,$arraySectionCount,$testing);
                    if( $testing ) {
                        echo "Regular arraySectionCount=" . $arraySectionCount . "<br>";
                    }

                    //insert parent nested sections to resulting from node array
                    $resArr = $formNodeUtil->createParentFormSectionTemplateRecursively($formNodeHolderEntity, $formNode, $resArr, $arraySectionCount, $cycle);

                    //get common (merged) parent section
                    $parentFormNode = $formNodeUtil->getParentFormNodeSection($formNodeHolderEntity,$formNode);

                    if( $parentFormNode ) {
                        $parentFormNodeId = $parentFormNode->getId();
                    }
                }

                //process userWrapper case
                $formNodeValue = $formNodeUtil->processFormNodeValue($formNode,$receivingEntity,$formNodeValue);
                //echo "formNodeValue=$formNodeValue<br>";

                $formNodeArr = array(
                    'formNode' => $formNode,
                    'formNodeId' => $formNodeId,
                    'formNodeHolderEntity' => $formNodeHolderEntity,
                    'receivingEntity' => $receivingEntity,
                    'cycle' => $cycle,
                    'formNodeValue' => $formNodeValue,
                    'single' => 'single',
                    'arraySectionCount' => $arraySectionCount,
                    //'arraySectionIndex' => null
                );

                $template = $this->twig->render('AppUserdirectoryBundle/FormNode/formnode_fields.html.twig', $formNodeArr); //->getContent()
                //dump($template);exit('111');
                //form form node array element
                $newParentFormNodeId = null;
                if( $parentFormNodeId ) {
                    $newParentFormNodeId = $formNodeUtil->getFormNodeIdWithSectionCount($parentFormNodeId,$arraySectionCount);
                }
                
                $res = array(
                    'formNodeHolderId' => $formNodeHolderId,
                    'parentFormNodeId' => $newParentFormNodeId,
                    'formNodeId' => $formNodeId,
                    'simpleFormNode' => true,
                    'formNodeObjectType' => $formNode->getObjectType() . "",
                    'formNodeValue' => $formNodeValue,
                    'formNodeHtml' => $template,
                    'arraySectionCount' => null
                    //'parentFormnodeHolderId' => $parentFormnodeHolderId, //parent messageCategory Id
                    //'idBreadcrumbsArr' => $idBreadcrumbsArr    //implode("=>",$idBreadcrumbsArr)
                );
                
                $resArr[] = $res;
                //////////////// EOF Regular form node /////////////////////
            }//if

        }//foreach
        return $resArr;
    }
//
//    public function getInstitutionByGlobalFelltype( $globalFellType ) {
//
//    }

//    public function getFellowshipInstitutions_ORIG() {
//        $repository = $this->em->getRepository(Institution::class);
//        $dql = $repository->createQueryBuilder('list');
//
//        $dql->where("list.abbreviation = :wcm OR list.abbreviation = :washu");
//
//        $query = $dql->getQuery();
//
//        $query->setParameters(
//            array(
//                'wcm' => 'WCM',
//                'washu' => 'WashU',
//            )
//        );
//
//        $institutions = $query->getResult();
//        return $institutions;
//    }

    //get all fellowship visa status
    public function getFellowshipVisaStatuses( $asEntities=false, $idName = true ) {
        $em = $this->em;

        //process.py script: replaced namespace by ::class: ['AppFellAppBundle:VisaStatus'] by [VisaStatus::class]
        $repository = $em->getRepository(VisaStatus::class);
        $dql = $repository->createQueryBuilder('list');

        $dql->where("list.type = :typedef OR list.type = :typeadd");
        $dql->orderBy("list.orderinlist","ASC");

        $query = $dql->getQuery();

        $query->setParameter('typedef', 'default')->setParameter('typeadd', 'user-added');

        $fellTypes = $query->getResult();
        //echo "fellTypes count=".count($fellTypes)."<br>";

        if( $asEntities ) {
            return $fellTypes;
        }

        $filterTypeArr = array();

        //add statuses
        foreach( $fellTypes as $type ) {
            //echo "type: id=".$type->getId().", name=".$type->getName()."<br>";
            if( $idName ) {
                $filterTypeArr[$type->getId()] = $type->getName();
            } else {
                $filterTypeArr[$type->getName()] = $type->getName();
            }
        }

        return $filterTypeArr;
    }

//    public function getFellowshipTypesWithSpecials_OLD() {
//        $em = $this->em;
//
//        //get list of fellowship type with extra "ALL"
//        $repository = $em->getRepository('AppUserdirectoryBundle:FellowshipSubspecialty');
//        $dql = $repository->createQueryBuilder('list');
//        //$dql->select("list.id as id, list.name as text")
//        $dql->leftJoin("list.parent","parent");
//        $dql->where("list.type = :typedef OR list.type = :typeadd");
//        $dql->andWhere("parent.name LIKE '%Pathology%' OR parent.name LIKE '%Clinical Molecular Genetics%' OR parent IS NULL");
//        //$dql->andWhere("parent.name LIKE '%Pathology%'");
//        $dql->orderBy("list.orderinlist","ASC");
//
//        $query = $em->createQuery($dql);
//
//        $query->setParameters( array(
//            'typedef' => 'default',
//            'typeadd' => 'user-added',
//            //'parentName' => 'Pathology'
//        ));
//
//        $fellTypes = $query->getResult();
//
//        //add special cases
////        $specials = array(
////            "ALL" => "ALL",
////        );
//
////        $filterType = array();
////        foreach( $specials as $key => $value ) {
////            $filterType[$key] = $value;
////        }
//
//        //add statuses
//        foreach( $fellTypes as $type ) {
//            //echo "type: id=".$status->getId().", name=".$status->getName()."<br>";
//            $filterType[$type->getId()] = $type->getName();
//        }
//
//        return $filterType;
//    }


    //check if the user can view this fellapp application: user is Observers/Interviewers or hasSameFellowshipTypeId
    public function hasFellappPermission( $user, $fellapp ) {

        //$res = false;

        $userSecUtil = $this->container->get('user_security_utility');
        if( $userSecUtil->hasGlobalUserRole( "ROLE_FELLAPP_ADMIN", $user ) ) {
            return true;
        }

        //if user is observer of this fellapp
        if( $fellapp->getObservers()->contains($user) ) {
            return true;
        }

        //if user is interviewer of this fellapp
        //if( $fellapp->getInterviews()->contains($user) ) {
        if( $fellapp->getInterviewByUser($user) ) {
            return true;
        }

        //echo "res=".$res."<br>";

        //if user has the same fellapp type as this fellapp
        if( $fellapp->getFellowshipSubspecialty() && $this->hasSameFellowshipTypeId($user, $fellapp->getFellowshipSubspecialty()->getId()) ) {
            return true;
        }

        if( $this->isApplicant($user,$fellapp) ) {
            return true;
        }

        //echo "res=".$res."<br>";
        //exit('hasFellappPermission return false'); //testing exit
        return false;
    }

    public function isApplicant( $user, $fellapp ) {
        $applicant = $fellapp->getUser();
        if( $applicant && $user ) {
            if( $applicant->getId() === $user->getId() ) {
                return true;
            }
        }
    }

    public function hasPublicApplicantRole( $user=NULL ) {
        if( !$user ) {
            $user = $this->security->getUser();
        }
        if($user && in_array('ROLE_FELLAPP_PUBLIC_SUBMITTER', $user->getRoles(), true)) {
            return true;
        }
        return false;
    }

    //check fellowship types based on the user roles
    //Old concept:
    //Role used to have obligatory institution and fellowship subspecialty
    //fellowship subspecialty  used to have obligatory institution
    //So, this function checks if both institution are matched or in the same tree branch
    //New concept:
    //for multitenancy does not require such strict institution checks
    // => compare if only both institutions are present
    public function hasSameFellowshipTypeId( $user, $felltypeid ) {
        $em = $this->em;
        $userSecUtil = $this->container->get('user_security_utility');

        if( $userSecUtil->hasGlobalUserRole( "ROLE_FELLAPP_ADMIN", $user ) ) {
            return true;
        }

        //echo "felltypeid=".$felltypeid."<br>";

        foreach( $user->getRoles() as $rolename ) {
            $roleObject = $em->getRepository(Roles::class)->findOneByName($rolename);
            if( $roleObject ) {
                $fellowshipSubspecialty = $roleObject->getFellowshipSubspecialty();
                if( $fellowshipSubspecialty ) {
                    //echo "fellowshipSubspecialty->getId()=".$fellowshipSubspecialty->getId()."<br>";
                    if( $felltypeid == $fellowshipSubspecialty->getId() ) {
                        //it is safer to check also for fellowshipSubspecialty's institution is under roleObject's institution
                        //echo "roleObject->getInstitution=".$roleObject->getInstitution()."<br>";
                        //echo "fellowshipSubspecialty->getInstitution=".$fellowshipSubspecialty->getInstitution()."<br>";

                        //compare if only both institutions are present
                        if( !$roleObject->getInstitution() || !$fellowshipSubspecialty->getInstitution() ) {
                            return true;
                        }

                        if( $em->getRepository(Institution::class)->isNodeUnderParentnode(
                            $roleObject->getInstitution(),
                            $fellowshipSubspecialty->getInstitution()
                        ) ) {
                            return true;
                        }
                    }
                }
            }
        }

        //exit('hasSameFellowshipTypeId return false'); //testing exit
        return false;
    }

    //get based on roles
    public function getCoordinatorsOfFellAppEmails($fellapp) {
        return $this->getEmailsOfFellApp( $fellapp, "_COORDINATOR_" );
    }
    //get based on roles
    public function getDirectorsOfFellAppEmails($fellapp) {
        return $this->getEmailsOfFellApp( $fellapp, "_DIRECTOR_" );
    }
    //get based on roles
    public function getCoordinatorsOfFellApp( $fellapp ) {
        return $this->getUsersOfFellAppByRole( $fellapp, "_COORDINATOR_" );
    }
    //get based on roles
    public function getDirectorsOfFellApp( $fellapp ) {
        return $this->getUsersOfFellAppByRole( $fellapp, "_DIRECTOR_" );
    }

    //get coordinator of given fellapp
    public function getUsersOfFellAppByRole( $fellapp, $roleName ) {

        if( !$fellapp ) {
            return null;
        }

        //$em = $this->em;

        $fellowshipSubspecialty = $fellapp->getFellowshipSubspecialty();
        //echo "fellowshipSubspecialty=".$fellowshipSubspecialty."<br>";

        //Try to get Global Fellowship Specialty instead? - NO. Logic:
        //Global Fellowship Specialty should be used only on the Hub.
        //Notification emails to be send to directors, coordinators, interviewers ONLY ON internal institutional server (NOT HUB).
        //=>Don't try to getGlobalFellowshipSpecialty for notification emails
        //Maybe we should use global specialty too because withdrawn is done on the hub server where global fellowship specialty is used
        if( !$fellowshipSubspecialty ) {
            $fellowshipSubspecialty = $fellapp->getGlobalFellowshipSpecialty();
        }

        if( !$fellowshipSubspecialty ) {
            return null;
        }

        return $this->getUsersOfFellowshipSubspecialtyByRole($fellowshipSubspecialty,$roleName);

//        $coordinatorFellTypeRole = null;
//
//        $roles = $em->getRepository('AppUserdirectoryBundle:Roles')->findByFellowshipSubspecialty($fellowshipSubspecialty);
//        foreach( $roles as $role ) {
//            if( strpos((string)$role,$roleName) !== false ) {
//                $coordinatorFellTypeRole = $role;
//                break;
//            }
//        }
//
//        $users = $em->getRepository('AppUserdirectoryBundle:User')->findUserByRole($coordinatorFellTypeRole);
//
//        return $users;
    }
    public function getUsersOfFellowshipSubspecialtyByRole( $fellowshipSubspecialty, $roleName ) {

        if( !$fellowshipSubspecialty ) {
            return null;
        }

//        $coordinatorFellTypeRole = null;
//        $roles = $this->em->getRepository('AppUserdirectoryBundle:Roles')->findByFellowshipSubspecialty($fellowshipSubspecialty);
//        foreach( $roles as $role ) {
//            if( strpos((string)$role,$roleName) !== false ) {
//                $coordinatorFellTypeRole = $role;
//                break;
//            }
//        }
        $coordinatorFellTypeRole = $this->getRoleByFellowshipSubspecialtyAndRolename($fellowshipSubspecialty,$roleName );

        $users = $this->em->getRepository(User::class)->findUserByRole($coordinatorFellTypeRole);

        return $users;
    }
    //Get role (ROLE_FELLAPP_DIRECTOR_WCM_PAINMEDICINE) by
    // fellowship specialty name ($fellowshipSubspecialty->getName()) and partial role name (_DIRECTOR_)
    //$roleName is a partial role name: _DIRECTOR_
    //$fellowshipSubspecialty - list of FellowshipSubspecialty or GlobalFellowshipSpecialty
    public function getRoleByFellowshipSubspecialtyAndRolename( $fellowshipSubspecialty, $roleName ) {
        $roles = $this->getRolesByFellowshipSubspecialtyAndRolename( $fellowshipSubspecialty, $roleName );
        //echo "roles=" . count($roles) . "<br>";

        if( count($roles) > 0 ) {
            $role = $roles[0];
            return $role;
        }

        foreach( $roles as $role ) {
            if( strpos((string)$role,$roleName) !== false ) {
                return $role;
                break;
            }
        }

        return null;
    }
    //$roleName is a partial role name: _DIRECTOR_
    //$fellowshipSubspecialty - list of FellowshipSubspecialty or GlobalFellowshipSpecialty
    //TODO: figure out how to use institution for roles
    //Roles does not have GlobalFellowshipSpecialty => only roles with FellowshipSubspecialty will be found => will not work for GlobalFellowshipSpecialty
    //roles are assigned only by name (ROLE_FELLAPP_DIRECTOR_WCM_BLOODBANKINGANDTRANSFUSIONMEDICINE) =>
    //to distinguish role by institution on apply server with multiple institution, the role name must contain institution.
    //$fellowshipSpecialty has institution =>
    //role can be found by getting institution (WCM) and then use WCM in role search (ROLE_FELLAPP_DIRECTOR_WCM_BLOODBANKINGANDTRANSFUSIONMEDICINE)
    public function getRolesByFellowshipSubspecialtyAndRolename( $fellowshipSpecialty, $roleName ) {
        //$roles = $this->em->getRepository(Roles::class)->findByFellowshipSubspecialty($fellowshipSubspecialty);

        $fellowshipSpecialtyName = $fellowshipSpecialty->getName(); //Pain Medicine
        $fellowshipSpecialtyName = strtoupper(str_replace(' ', '', $fellowshipSpecialtyName)); //PAINMEDICINE

        // First, strip any existing underscores at the start/end
        $normalized = trim($roleName, '_');
        // Then wrap with underscores
        $roleName = '_' . $normalized . '_';

        //role example: ROLE_FELLAPP_DIRECTOR_SPECIALTY1
        $partialRoleName = 'ROLE_FELLAPP'.$roleName; //ROLE_FELLAPP_DIRECTOR_
        //echo '$fellowshipSubspecialtyName='.$fellowshipSubspecialtyName.', $partialRoleName='.$partialRoleName.'<br>';

        //role=ROLE_FELLAPP_DIRECTOR_WCM_BLOODBANKINGANDTRANSFUSIONMEDICINE
        //$roleNameBase: WCM or WashU (GlobalFellowshipSpecialty institution abbreviation)

        $institutionAbbreviation = $this->getNameInstitution($fellowshipSpecialty);
        //echo $fellowshipSpecialty.': $institutionAbbreviation='.$institutionAbbreviation.'<br>';

        //FellowshipSubspecialty
        $repository = $this->em->getRepository(Roles::class);
        $dql = $repository->createQueryBuilder("list");
        $dql->select('list');

        if( $institutionAbbreviation ) {
            $dql->where("list.name LIKE :name1 AND list.name LIKE :name2 AND list.name LIKE :name3");

            $parameters = array(
                "name1" => '%' . $partialRoleName . '%',
                "name2" => '%' . $fellowshipSpecialtyName . '%',
                "name3" => '%' . $institutionAbbreviation . '%'
            );
        } else {
            $dql->where("list.name LIKE :name1 AND list.name LIKE :name2");

            $parameters = array(
                "name1" => '%' . $partialRoleName . '%',
                "name2" => '%' . $fellowshipSpecialtyName . '%'
            );
        }

        $query = $dql->getQuery();
        foreach ($parameters as $__setParamKey => $__setParamValue) {
            $query->setParameter($__setParamKey, $__setParamValue);
        }


        $roles = $query->getResult();
        //echo "roles=" . count($roles) . "<br>";

        return $roles;
    }
    //$roleName is a partial role name: _DIRECTOR_
    //$institutionAbbreviation - WCM
    public function getRolesByFellowshipSubspecialtyNameAndRolename( $fellowshipSpecialtyName, $roleName, $institutionAbbreviation=null ) {
        //$roles = $this->em->getRepository(Roles::class)->findByFellowshipSubspecialty($fellowshipSubspecialty);

        //$fellowshipSpecialtyName = $fellowshipSpecialty->getName(); //Pain Medicine
        $fellowshipSpecialtyName = strtoupper(str_replace(' ', '', $fellowshipSpecialtyName)); //PAINMEDICINE

        // First, strip any existing underscores at the start/end
        $normalized = trim($roleName, '_');
        // Then wrap with underscores
        $roleName = '_' . $normalized . '_';

        //role example: ROLE_FELLAPP_DIRECTOR_SPECIALTY1
        $partialRoleName = 'ROLE_FELLAPP'.$roleName; //ROLE_FELLAPP_DIRECTOR_
        //echo '$fellowshipSubspecialtyName='.$fellowshipSubspecialtyName.', $partialRoleName='.$partialRoleName.'<br>';

        //role=ROLE_FELLAPP_DIRECTOR_WCM_BLOODBANKINGANDTRANSFUSIONMEDICINE
        //$roleNameBase: WCM or WashU (GlobalFellowshipSpecialty institution abbreviation)

        //$institutionAbbreviation = $this->getNameInstitution($fellowshipSpecialty);
        //echo $fellowshipSpecialty.': $institutionAbbreviation='.$institutionAbbreviation.'<br>';

        //FellowshipSubspecialty
        $repository = $this->em->getRepository(Roles::class);
        $dql = $repository->createQueryBuilder("list");
        $dql->select('list');

        if( $institutionAbbreviation ) {
            $dql->where("list.name LIKE :name1 AND list.name LIKE :name2 AND list.name LIKE :name3");

            $parameters = array(
                "name1" => '%' . $partialRoleName . '%',
                "name2" => '%' . $fellowshipSpecialtyName . '%',
                "name3" => '%' . $institutionAbbreviation . '%'
            );
        } else {
            $dql->where("list.name LIKE :name1 AND list.name LIKE :name2");

            $parameters = array(
                "name1" => '%' . $partialRoleName . '%',
                "name2" => '%' . $fellowshipSpecialtyName . '%'
            );
        }

        $query = $dql->getQuery();
        foreach ($parameters as $__setParamKey => $__setParamValue) {
            $query->setParameter($__setParamKey, $__setParamValue);
        }


        $roles = $query->getResult();
        //echo "roles=" . count($roles) . "<br>";

        return $roles;
    }
    public function getRoleByFellowshipSubspecialtyAndRolename_ORIG( $fellowshipSubspecialty, $roleName ) {
        //process.py script: replaced namespace by ::class: ['AppUserdirectoryBundle:Roles'] by [Roles::class]
        $roles = $this->em->getRepository(Roles::class)->findByFellowshipSubspecialty($fellowshipSubspecialty);
        foreach( $roles as $role ) {
            if( strpos((string)$role,$roleName) !== false ) {
                return $role;
                break;
            }
        }

        return null;
    }

    //Get root abbreviation (WCM or WASHU)
    public function getNameInstitution( $fellowshipSpecialty, $uppercase=true ) {
        $institutionRootAbbreviation = null;
        $institution = $fellowshipSpecialty->getInstitution();
        if( !$institution ) {
            //$logger = $this->container->get('logger');
            //$logger->notice("getNameInstitution: $fellowshipSpecialty does not have institution");
        }
        return $this->getAbbreviationFromInstitution($institution,$uppercase);
    }
    //return institution Weill Cornell Medicine
    public function getAbbreviationFromInstitution( $institution, $uppercase=true ) {
        //$logger = $this->container->get('logger');
        $institutionRootAbbreviation = null;
        if( $institution ) {
            $institutionRootAbbreviation = $institution->getRootAbbreviation();
            if( $uppercase && $institutionRootAbbreviation ) {
                $institutionRootAbbreviation = strtoupper($institutionRootAbbreviation);
            }
        } else {
            //$logger->notice("getNameFromInstitution: institution is NULL");
        }
        return $institutionRootAbbreviation;
    }
    //return institution Weill Cornell Medicine
    public function getNameFromInstitution( $institution, $uppercase=true ) {
        //$logger = $this->container->get('logger');
        $institutionRootAbbreviation = null;
        if( $institution ) {
            $institutionRootAbbreviation = $institution->getRootAbbreviation();
            if( $uppercase && $institutionRootAbbreviation ) {
                $institutionRootAbbreviation = strtoupper($institutionRootAbbreviation);
            }
        } else {
            //$logger->notice("getNameFromInstitution: institution is NULL");
        }
        return $institutionRootAbbreviation;
    }
    //return department name ('Department of Pathology and Immunology')
    public function getDepartmentNameFromInstitution( $institution, $uppercase=true ) {
        $departmentName = null;
        if( $institution ) {
            $departmentName = $institution->getName();
            if( $uppercase && $departmentName ) {
                $departmentName = strtoupper($departmentName);
            }
        }
        return $departmentName;
    }

    //Generic fell app user to submit the form without login.
    // This user will be logged in programmatically on the /apply/ page,
    // so the fellapp form will open/work correctly (mainly required by JS to populate the form correctly)
    public function findFellappDefaultUser() {
        //error_reporting(E_ALL ^ E_WARNING);
        $systemusers = $this->em->getRepository(User::class)->findOneByPrimaryPublicUserId('fellapp_public_submitter');
        return $systemusers;
    }

    public function getEmailsOfFellApp( $fellapp, $roleName ) {

        $users = $this->getUsersOfFellAppByRole( $fellapp, $roleName );
        //echo "fellapp ID=".$fellapp->getId().", roleName=$roleName <br>";
        //dump($users); ///testing

        $emails = array();
        if( $users && count($users) > 0 ) {
            foreach( $users as $user ) {
                $emails[] = $user->getEmail();
            }
        }

        //echo "coordinator emails<br>";
        //print_r($emails);
        //exit('1');

        return $emails;
    }

    //send confirmation email to the corresponding Fellowship director and coordinator
    public function sendConfirmationEmailsOnApplicationPopulation( $fellowshipApplication, $applicant ) {
        $fellappUtil = $this->container->get('fellapp_util');
        $logger = $this->container->get('logger');
        $userSecUtil = $this->container->get('user_security_utility');

        $directorEmails = $fellappUtil->getDirectorsOfFellAppEmails($fellowshipApplication);
        $coordinatorEmails = $fellappUtil->getCoordinatorsOfFellAppEmails($fellowshipApplication);
        $responsibleEmails = array_unique (array_merge ($coordinatorEmails, $directorEmails));
        $logger->notice("Send confirmation email (fellowship application ".$fellowshipApplication->getId()." populated in DB) to the directors and coordinators emails " . implode(", ",$responsibleEmails));

        //[FellowshipType Fellowship] FirstNameOfApplicant LastNameOfApplicant's application received
        $populatedSubjectFellApp = "[".$fellowshipApplication->getFellowshipSubspecialty()." Fellowship] ".$applicant->getUsernameShortest()."'s application received";

        /////////////// Configuring the Request Context per Command ///////////////
        // http://symfony.com/doc/current/cookbook/console/request_context.html
        //replace by $router = $userSecUtil->getRequestContextRouter();
        $liveSiteRootUrl = $userSecUtil->getSiteSettingParameter('liveSiteRootUrl');    //http://c.med.cornell.edu/
        //parse_url returns no 'host' if the stored value lacks a scheme (e.g. 'view.med.cornell.edu/order/')
        if( $liveSiteRootUrl && strpos($liveSiteRootUrl,'://') === false ) {
            $liveSiteRootUrl = 'http://' . ltrim($liveSiteRootUrl,'/');
        }
        $liveSiteHost = $liveSiteRootUrl ? parse_url($liveSiteRootUrl, PHP_URL_HOST) : null; //c.med.cornell.edu
        //echo "liveSiteHost=".$liveSiteHost."; ";

        $connectionChannel = $userSecUtil->getSiteSettingParameter('connectionChannel');
        if( !$connectionChannel ) {
            $connectionChannel = 'http';
        }

        $context = $this->container->get('router')->getContext();
        if( $liveSiteHost ) {
            $context->setHost($liveSiteHost);
            $context->setScheme($connectionChannel);
        }
        //$context->setBaseUrl('/order');
        /////////////// EOF Configuring the Request Context per Command ///////////////

        //FirstNameOfApplicant LastNameOfApplicant has submitted a new application to your FellowshipType StartDate'sYear(suchAs2018) fellowship
        // on SubmissionDate and you can access it here: LinkToGeneratedApplicantPDF.
        //To mark this application as priority, please click the following link and log in if prompted:
        //LinkToChangeStatusOfApplicationToPriority
        $linkToGeneratedApplicantPDF = $this->container->get('router')->generate(
            'fellapp_view_pdf',
            array(
                'id' => $fellowshipApplication->getId()
            ),
            UrlGeneratorInterface::ABSOLUTE_URL
        );
        $linkToGeneratedApplicantPDF = $this->convertToHref($linkToGeneratedApplicantPDF);
        //echo "linkToGeneratedApplicantPDF=".$linkToGeneratedApplicantPDF."; ";

        $linkToChangeStatusOfApplicationToPriority = $this->container->get('router')->generate(
            'fellapp_status_email',
            array(
                'id' => $fellowshipApplication->getId(),
                'status' => 'priority'
            ),
            UrlGeneratorInterface::ABSOLUTE_URL
        );
        $linkToChangeStatusOfApplicationToPriority = $this->convertToHref($linkToChangeStatusOfApplicationToPriority);

        $linkToList = $this->container->get('router')->generate(
            'fellapp_home',
            array(
                'filter[startDates]' => $fellowshipApplication->getStartDate()->format('Y'), //2018
                'filter[filter]' => $fellowshipApplication->getFellowshipSubspecialty()->getId()
            ),
            UrlGeneratorInterface::ABSOLUTE_URL
        );
        $linkToList = $this->convertToHref($linkToList);

        $creationDate = $fellowshipApplication->getCreatedate();
        $creationDate->setTimezone(new \DateTimeZone('America/New_York'));
        $creationDateStr = $creationDate->format('m/d/Y h:i A T');

        //$break = "\r\n";
        $break = "<br>";
        $populatedBodyFellApp = $applicant->getUsernameShortest()." has submitted a new application to your ".$fellowshipApplication->getFellowshipSubspecialty().
            " ".$fellowshipApplication->getStartDate()->format('Y')."'s fellowship on ".$creationDateStr.
            " and you can access it here: ".$break.$linkToGeneratedApplicantPDF;
        $populatedBodyFellApp .= $break.$break."To mark this application as priority, please click the following link and log in if prompted:".
            $break.$linkToChangeStatusOfApplicationToPriority;

        //To view the list of all received FellowshipType FellowshipYear applications, please follow this link:
        $populatedBodyFellApp .= $break.$break."To view the list of all received ".
            $fellowshipApplication->getFellowshipSubspecialty()." ".$fellowshipApplication->getStartDate()->format('Y')." applications, please follow this link:".$break;
        $populatedBodyFellApp .= $linkToList;

        //If you are off site, please connect via VPN first ( https://its.weill.cornell.edu/services/wifi-networks/vpn ) and then follow the links above.
        $remoteAccessUrl = $userSecUtil->getSiteSettingParameter('remoteAccessUrl');
        if( $remoteAccessUrl ) {
            $remoteAccessUrl = "(".$remoteAccessUrl.")";
        }
        //$populatedBodyFellApp .= $break.$break."If you are off site, please connect via VPN first $remoteAccessUrl and then follow the links above.";
        $populatedBodyFellApp .=
            $break . $break .
            'If you are off site, please connect via VPN first <a href="' .
            $remoteAccessUrl . '" target="_blank">' .
            $remoteAccessUrl . '</a> and then follow the links above.';

        $emailUtil = $this->container->get('user_mailer_utility');
        $emailUtil->sendEmail( $responsibleEmails, $populatedSubjectFellApp, $populatedBodyFellApp );
        //return $responsibleEmails;
    }

    public function convertToHref($url, $urlName=null) {
        if( $urlName ) {
            return '<a href="'.$url.'">'.$urlName.'</a>';
        }
        return '<a href="'.$url.'">'.$url.'</a>';
    }
    
    //add based on interviewers in FellowshipSubspecialty object
    //TODO: rewrite and test add default interviewers based on roles and discard interviewers, coordinator, directors in FellowshipSubspecialty object?
    public function addDefaultInterviewers( $fellapp ) {

        $fellowshipSubspecialty = $fellapp->getFellowshipSubspecialty();

        foreach( $fellowshipSubspecialty->getInterviewers() as $interviewer ) {

            if( $this->isInterviewerExist($fellapp,$interviewer) == false ) {
                $interview = new Interview();
                $interview->setInterviewer($interviewer);
                $interview->setLocation($interviewer->getMainLocation());
                $interview->setInterviewDate($fellapp->getInterviewDate());
                $fellapp->addInterview($interview);
            }

        }

    }

    public function isInterviewerExist( $fellapp, $interviewer ) {
        foreach( $fellapp->getInterviews() as $interview ) {
            if( $interview->getInterviewer() && $interview ) {
                if( $interview->getInterviewer()->getId() == $interviewer->getId() ) {
                    return true;
                }
            }
        }
        return false;
    }

    





    public function addEmptyFellAppFields($fellowshipApplication) {
        //exit('addEmptyFellAppFields');
        $em = $this->em;
        //$userSecUtil = $this->container->get('user_security_utility');
        //$systemUser = $userSecUtil->findSystemUser();
        $user = $fellowshipApplication->getUser();
        $author = $this->security->getUser();

        //Pathology Fellowship Applicant in EmploymentStatus
        //process.py script: replaced namespace by ::class: ['AppUserdirectoryBundle:EmploymentType'] by [EmploymentType::class]
        $employmentType = $em->getRepository(EmploymentType::class)->findOneByName("Pathology Fellowship Applicant");
        if( !$employmentType ) {
            throw new EntityNotFoundException('Unable to find entity by name='."Pathology Fellowship Applicant");
        }
        if( count($user->getEmploymentStatus()) == 0 ) {
            $employmentStatus = new EmploymentStatus($author);
            $employmentStatus->setEmploymentType($employmentType);
            $user->addEmploymentStatus($employmentStatus);
        }

        //citizenships
        $this->addEmptyCitizenships($fellowshipApplication);

        //locations
        $this->addEmptyLocations($fellowshipApplication);

        //Education
        $this->addEmptyTrainings($fellowshipApplication);

        //National Boards: oleg_fellappbundle_fellowshipapplication_examinations_0_USMLEStep1DatePassed
        $this->addEmptyNationalBoards($fellowshipApplication);

        //Medical Licensure: oleg_fellappbundle_fellowshipapplication[stateLicenses][0][licenseNumber]
        $this->addEmptyStateLicenses($fellowshipApplication);

        //Board Certification
        $this->addEmptyBoardCertifications($fellowshipApplication);

        //References
        $this->addEmptyReferences($fellowshipApplication);

    }


    //app_fellappbundle_fellowshipapplication_references_0_name
    public function addEmptyReferences($fellowshipApplication) {

        $author = $this->security->getUser();
        $references = $fellowshipApplication->getReferences();
        $count = count($references);

        //must be 4
        //Remove the fourth letter of recommendation from the front end application form => 3 references
        for( $count; $count < 3; $count++  ) {

            $reference = new Reference($author);
            $fellowshipApplication->addReference($reference);

        }

    }

    public function addEmptyBoardCertifications($fellowshipApplication) {

        $author = $this->security->getUser();
        $boardCertifications = $fellowshipApplication->getBoardCertifications();
        $count = count($boardCertifications);

        //must be 3
        for( $count; $count < 3; $count++  ) {

            $boardCertification = new BoardCertification($author);
            $fellowshipApplication->addBoardCertification($boardCertification);
            $fellowshipApplication->getUser()->getCredentials()->addBoardCertification($boardCertification);

        }

    }

    //app_fellappbundle_fellowshipapplication[stateLicenses][0][licenseNumber]
    public function addEmptyStateLicenses($fellowshipApplication) {

        $author = $this->security->getUser();

        $stateLicenses = $fellowshipApplication->getStateLicenses();

        $count = count($stateLicenses);

        //must be 2
        for( $count; $count < 2; $count++  ) {

            $license = new StateLicense($author);
            $fellowshipApplication->addStateLicense($license);
            $fellowshipApplication->getUser()->getCredentials()->addStateLicense($license);

        }

    }

    public function addEmptyNationalBoards($fellowshipApplication) {

        $author = $this->security->getUser();

        $examinations = $fellowshipApplication->getExaminations();

        if( count($examinations) == 0 ) {
            $examination = new Examination($author);
            $fellowshipApplication->addExamination($examination);
        } else {
            //$examination = $examinations[0];
        }

    }

    public function addEmptyCitizenships($fellowshipApplication) {
        $author = $this->security->getUser();

        $citizenships = $fellowshipApplication->getCitizenships();

        if( count($citizenships) == 0 ) {
            $citizenship = new Citizenship($author);
            $fellowshipApplication->addCitizenship($citizenship);
        } else {
            //
        }
    }

    public function addEmptyLocations($fellowshipApplication) {
        //echo "### addEmptyLocations start ###<br>";
        //echo "addEmptyLocations: before count=".count($fellowshipApplication->getLocations())."<br>";
        //eager-join locationTypes once so hasLocationTypeName() below doesn't lazy-load the
        //locationTypes ManyToMany collection per Location, once per addLocationByType() call
        $user = $fellowshipApplication->getUser();
        if( $user && $user->getId() ) {
            $userLocations = $this->em->getRepository(Location::class)->createQueryBuilder('location')
                ->leftJoin('location.locationTypes', 'locationTypes')->addSelect('locationTypes')
                ->where('location.user = :user')
                ->setParameter('user', $user)
                ->getQuery()->getResult();
        } else {
            //new, not-yet-persisted user (e.g. brand new fellowship application): nothing to query yet
            $userLocations = $user ? $user->getLocations() : array();
        }

        $this->addLocationByType($fellowshipApplication,"Present Address", $userLocations);
        $this->addLocationByType($fellowshipApplication,"Permanent Address", $userLocations);
        $this->addLocationByType($fellowshipApplication,"Work Address", $userLocations);

        //echo "addEmptyLocations: after count=".count($fellowshipApplication->getLocations())."<br>";
        //echo "### addEmptyLocations eof ###<br>";
    }
    public function addLocationByType($fellowshipApplication,$typeName,$userLocations=null) {
        //echo "addLocationByType: $typeName <br>";
        $user = $fellowshipApplication->getUser();

//        foreach($user->getLocations() as $userLocation) {
//            echo "1 userLocation ID=".$userLocation->getId().", name=".$userLocation->getName()."<br>";
//        }

        $specificLocation = null;

        foreach( ($userLocations !== null ? $userLocations : $user->getLocations()) as $location ) {
            if( $location->hasLocationTypeName($typeName) ) {
                //echo "Assign location ID=".$location->getId().", name=".$location->getName()."<br>";
                $specificLocation = $location;
                break;
            }
        }

        //echo "specificLocation=".$specificLocation."<br>";
        if( !$specificLocation ) {
            $locationType = $this->em->getRepository(LocationTypeList::class)->findOneByName($typeName);
            if( !$locationType ) {
                throw new EntityNotFoundException('Unable to find entity by name='.$typeName);
            }

            //echo "new Location: $typeName <br>";
            $specificLocation = new Location();
            $specificLocation->setName('Fellowship Applicant '.$typeName);
            $specificLocation->addLocationType($locationType);
            $user->addLocation($specificLocation);
            $fellowshipApplication->addLocation($specificLocation);
        } else {
            //$specificLocation exists, make sure it has been added to the fellowship application
            //echo "Existed specificLocation=".$specificLocation->getName()."<br>";
            $user->addLocation($specificLocation);
            $fellowshipApplication->addLocation($specificLocation);
        }
//        foreach($user->getLocations() as $userLocation) {
//            echo "2 userLocation ID=".$userLocation->getId().", name=".$userLocation->getName()."<br>";
//        }
    }

    //Find an existing Location of the given user matching the full field combination
    //(name, location type, GeoLocation fields, phones). Reuse it instead of creating
    //a duplicate Location during application population. Returns NULL if no match.
    public function findMatchingLocation( $user, $name, $locationType, $geoLocation=NULL, $phone='', $mobile='', $fax='' ) {
        if( !$user ) {
            return NULL;
        }

        foreach( $user->getLocations() as $location ) {
            if( !$this->sameLocationString($location->getName(), $name) ) {
                continue;
            }
            if( $locationType && !$location->getLocationTypes()->contains($locationType) ) {
                continue;
            }
            if( !$this->sameGeoLocation($location->getGeoLocation(), $geoLocation) ) {
                continue;
            }
            if( !$this->sameLocationString($location->getPhone(), $phone) ) {
                continue;
            }
            if( !$this->sameLocationString($location->getMobile(), $mobile) ) {
                continue;
            }
            if( !$this->sameLocationString($location->getFax(), $fax) ) {
                continue;
            }
            return $location;
        }

        return NULL;
    }

    public function sameGeoLocation( $geoLocation1, $geoLocation2 ) {
        if( !$geoLocation1 && !$geoLocation2 ) {
            return true;
        }
        if( !$geoLocation1 || !$geoLocation2 ) {
            return false;
        }
        if( !$this->sameLocationString($geoLocation1->getStreet1(), $geoLocation2->getStreet1()) ) {
            return false;
        }
        if( !$this->sameLocationString($geoLocation1->getStreet2(), $geoLocation2->getStreet2()) ) {
            return false;
        }
        if( !$this->sameLocationString($geoLocation1->getZip(), $geoLocation2->getZip()) ) {
            return false;
        }
        if( !$this->sameLocationEntity($geoLocation1->getCity(), $geoLocation2->getCity()) ) {
            return false;
        }
        if( !$this->sameLocationEntity($geoLocation1->getState(), $geoLocation2->getState()) ) {
            return false;
        }
        if( !$this->sameLocationEntity($geoLocation1->getCounty(), $geoLocation2->getCounty()) ) {
            return false;
        }
        if( !$this->sameLocationEntity($geoLocation1->getCountry(), $geoLocation2->getCountry()) ) {
            return false;
        }
        return true;
    }

    private function sameLocationString( $value1, $value2 ) {
        return mb_strtolower(trim((string)$value1)) === mb_strtolower(trim((string)$value2));
    }

    //Compare two list entities (CityList, States, Countries): by id when both are persisted,
    //by string representation otherwise (candidate GeoLocation may be unpersisted)
    private function sameLocationEntity( $entity1, $entity2 ) {
        if( !$entity1 && !$entity2 ) {
            return true;
        }
        if( !$entity1 || !$entity2 ) {
            return false;
        }
        $id1 = $entity1->getId();
        $id2 = $entity2->getId();
        if( $id1 !== NULL && $id2 !== NULL ) {
            return $id1 === $id2;
        }
        return $this->sameLocationString((string)$entity1, (string)$entity2);
    }

    public function addEmptyTrainings($fellowshipApplication) {
        //exit('addEmptyTrainings');
        //set TrainingType
        $this->addTrainingByType($fellowshipApplication,"Undergraduate",1);
        //exit('addEmptyTrainings: testing');
        $this->addTrainingByType($fellowshipApplication,"Graduate",2);
        $this->addTrainingByType($fellowshipApplication,"Medical",3);
        $this->addTrainingByType($fellowshipApplication,"Residency",4);
        $this->addTrainingByType($fellowshipApplication,"Post-Residency Fellowship",5);

        $maxNumber = 1;
        $this->addTrainingByType($fellowshipApplication,"GME",6,$maxNumber);
        //$this->addTrainingByType($fellowshipApplication,"GME",6,$maxNumber);

        $maxNumber = 3;
        $this->addTrainingByType($fellowshipApplication,"Other",7,$maxNumber);
        //$this->addTrainingByType($fellowshipApplication,"Other",8,$maxNumber);
        //$this->addTrainingByType($fellowshipApplication,"Other",9,$maxNumber);

    }
    public function addTrainingByType($fellowshipApplication,$typeName,$orderinlist,$maxNumber=1) {

        $user = $fellowshipApplication->getUser();

        $specificTraining = null;

        // BUG FIX: Check entity's trainings, not user's trainings
        // The entity may have its own collection of trainings separate from the user's
        $trainings = $fellowshipApplication->getTrainings();

        $count = 0;

        //echo "addTrainingByType: ".$typeName.": trainings=".count($trainings)."<br>";
        foreach( $trainings as $training ) {
            if( $training->getTrainingType() && $training->getTrainingType()->getName()."" == $typeName ) {
                $count++;
                //echo $typeName.": count=".$count."<br>";
            }
        }

        //add up to maxNumber
        //echo $typeName.": init maxNumber=".$maxNumber.", count=".$count."<br>";
        for( $count; $count < $maxNumber; $count++ ) {
            //echo "addSingleTraining: maxNumber=".$maxNumber.", count=".$count."<br>";
            $this->addSingleTraining($fellowshipApplication,$typeName,$orderinlist);
        }

    }
    public function addSingleTraining($fellowshipApplication,$typeName,$orderinlist) {

        //echo "!!!!!!!!!! add single training with type=".$typeName."<br>";

        $author = $this->security->getUser();
        $training = new Training($author);
        $training->setOrderinlist($orderinlist);

        //process.py script: replaced namespace by ::class: ['AppUserdirectoryBundle:TrainingTypeList'] by [TrainingTypeList::class]
        $trainingType = $this->em->getRepository(TrainingTypeList::class)->findOneByName($typeName);
        $training->setTrainingType($trainingType);

        //s2id_oleg_fellappbundle_fellowshipapplication_trainings_1_jobTitle
        if( $typeName == 'Other' ) {
            //otherExperience1Name => jobTitle
            //if( !$training->getJobTitle() ) {
                $jobTitleEntity = new JobTitleList();
                $training->setJobTitle($jobTitleEntity);
            //}
        }

        $fellowshipApplication->addTraining($training);
        $fellowshipApplication->getUser()->addTraining($training);

    }


    public function createApplicantListExcel( $fellappids ) {
        
        $author = $this->security->getUser();
        $transformer = new DateTimeToStringTransformer(null,null,'d/m/Y');
        
        $ea = new Spreadsheet(); // ea is short for Excel Application
               
        $ea->getProperties()
            ->setCreator($author."")
            ->setTitle('Fellowship Applicants')
            ->setLastModifiedBy($author."")
            ->setDescription('Fellowship Applicants list in spreadsheet format')
            ->setSubject('PHP spreadsheet manipulation')
            ->setKeywords('spreadsheet php office')
            ->setCategory('programming')
            ;
        
        $ews = $ea->getSheet(0);
        $ews->setTitle('Fellowship Applicants');
        
        //align all cells to left
        $style = array(
            'alignment' => array(
                'horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_LEFT,
            )
        );
        $ews->getParent()->getDefaultStyle()->applyFromArray($style);
        
        $ews->setCellValue('A1', 'ID'); // Sets cell 'a1' to value 'ID 
        $ews->setCellValue('B1', 'First Name');
        $ews->setCellValue('C1', 'Last Name');
        $ews->setCellValue('D1', 'Medical Degree');
        $ews->setCellValue('E1', 'Medical School');
        $ews->setCellValue('F1', 'Residency Institution');
        $ews->setCellValue('G1', 'References');
        $ews->setCellValue('H1', 'Interview Score');
        $ews->setCellValue('I1', 'Interview Date');
        $ews->setCellValue('J1', 'Visa Status');
        $ews->setCellValue('K1', 'Country of Citizenship');
        
        $ews->setCellValue('L1', 'Interviewer');                //L
        $ews->setCellValue('M1', 'Date');                       //M
        $ews->setCellValue('N1', 'Academic Score');             //N
        $ews->setCellValue('O1', 'Personality Score');          //O
        $ews->setCellValue('P1', 'Overall Potential Score');    //P
        $ews->setCellValue('Q1', 'Total Score');                //Q
        $ews->setCellValue('R1', 'Language Proficiency');       //R
        $ews->setCellValue('S1', 'Comments');                   //S
        
        $row = 2;
        foreach( explode("-",$fellappids) as $fellappId ) {
        
        //process.py script: replaced namespace by ::class: ['AppFellAppBundle:FellowshipApplication'] by [FellowshipApplication::class]
            $fellapp = $this->em->getRepository(FellowshipApplication::class)->find($fellappId);
            if( !$fellapp ) {
                continue;
            }
            
            //check if author can have access to view this applicant
            //user who has the same fell type can view or edit
            if( $this->hasFellappPermission($author,$fellapp) == false ) {
                continue; //skip this applicant because the current user does not permission to view this applicant
            }
            
            $ews->setCellValue('A'.$row, $fellapp->getId());  
            $ews->setCellValue('B'.$row, $fellapp->getUser()->getFirstNameUppercase());
            $ews->setCellValue('C'.$row, $fellapp->getUser()->getLastNameUppercase());
            
            //Medical Degree
            $ews->setCellValue('D'.$row, $fellapp->getDegreeByTrainingTypeName('Medical'));
            
            //Medical School
            $ews->setCellValue('E'.$row, $fellapp->getSchoolByTrainingTypeName('Medical'));
            
            //Residency Institution
            $ews->setCellValue('F'.$row, $fellapp->getSchoolByTrainingTypeName('Residency'));
            
            //References
            $ews->setCellValue('G'.$row, $fellapp->getAllReferences());
            
            //Interview Score
            $totalScore = "";
            if( $fellapp->getInterviewScore() ) {
                $totalScore = $fellapp->getInterviewScore();
            }
            $ews->setCellValue('H'.$row, $totalScore );
	       
            //Interview Date                   
            $ews->setCellValue('I'.$row, $transformer->transform($fellapp->getInterviewDate()));

            //Visa Status
            $visaStatusesArr = [];
            $countriesArr = [];
            $citizenships = $fellapp->getCitizenships();
            foreach($citizenships as $citizenship) {
                $visaStatusesArr[] = $citizenship->getVisa();
                $countriesArr[] = $citizenship->getCountry();
            }
            // Convert arrays to comma‑separated strings
            $visaStatusStr = implode(', ', array_filter($visaStatusesArr));
            $countryStr = implode(', ', array_filter($countriesArr));
            //Visa Status
            $ews->setCellValue('J'.$row, $visaStatusStr);
            //Country of Citizenship
            $ews->setCellValue('K'.$row, $countryStr);
            
            $allTotalRanks = 0;
            
            foreach( $fellapp->getInterviews() as $interview ) {
            
                //Interviewer
                if( $interview->getInterviewer() ) {
                    $ews->setCellValue('L'.$row, $interview->getInterviewer()->getUsernameOptimal());
                }
                
                //Date
                $ews->setCellValue('M'.$row, $transformer->transform($interview->getInterviewDate()));
                
                //Academic Rank
                if( $interview->getAcademicRank() ) {
                    $ews->setCellValue('N'.$row, $interview->getAcademicRank()->getValue());
                }
                
                //Personality Rank
                if( $interview->getPersonalityRank() ) {
                    $ews->setCellValue('O'.$row, $interview->getPersonalityRank()->getValue());
                }
                
                //Potential Rank
                if( $interview->getPotentialRank() ) {
                    $ews->setCellValue('P'.$row, $interview->getPotentialRank()->getValue());
                }
                
                //Total Rank
                $ews->setCellValue('Q'.$row, $interview->getTotalRank());
                $allTotalRanks = $allTotalRanks + $interview->getTotalRank();
                
                //Language Proficiency
                if( $interview->getLanguageProficiency() ) {
                    $ews->setCellValue('R'.$row, $interview->getLanguageProficiency()->getName());
                }
                
                //Comments
                $ews->setCellValue('S'.$row, $interview->getComment());

                $row++;
            
            } //for each interview
            
            //space in case if there is no interviewers 
            if( count($fellapp->getInterviews()) == 0 ) {
                $row++;
            }
            
            //All Total Ranks:           
            $ews->setCellValue('A'.$row, "All Total Scores:");
            $ews->setCellValue('B'.$row, $allTotalRanks);
            
            //Avg Rank:
            $row++;
            $ews->setCellValue('A'.$row, "Avg Score:");
            $ews->setCellValue('B'.$row, $totalScore);
            
            $row = $row + 2;
        }
        
        //exit("ids=".$fellappids);
        
        
        // Auto size columns for each worksheet
        //\PHPExcel_Shared_Font::setAutoSizeMethod(\PHPExcel_Shared_Font::AUTOSIZE_METHOD_EXACT);
        foreach ($ea->getWorksheetIterator() as $worksheet) {

            $ea->setActiveSheetIndex($ea->getIndex($worksheet));

            $sheet = $ea->getActiveSheet();
            $cellIterator = $sheet->getRowIterator()->current()->getCellIterator();
            $cellIterator->setIterateOnlyExistingCells(true);
            foreach ($cellIterator as $cell) {
                $sheet->getColumnDimension($cell->getColumn())->setAutoSize(true);
            }
        }
               
        
        return $ea;
    }
    public function createApplicantListExcelSpout( $fellappids, $fileName ) {
        
        $author = $this->security->getUser();
        $transformer = new DateTimeToStringTransformer(null,null,'d/m/Y');

        //$writer = WriterFactory::create(Type::XLSX);
        $writer = WriterEntityFactory::createXLSXWriter();
        $writer->openToBrowser($fileName);

        $headerStyle = (new StyleBuilder())
            ->setFontBold()
            //->setFontItalic()
            ->setFontSize(12)
            ->setFontColor(Color::BLACK)
            ->setShouldWrapText()
            ->setBackgroundColor(Color::toARGB("E0E0E0"))
            ->build();

        $requestStyle = (new StyleBuilder())
            ->setFontSize(10)
            //->setShouldWrapText()
            ->build();

        $border = (new BorderBuilder())
            ->setBorderBottom(Color::GREEN, Border::WIDTH_THIN, Border::STYLE_DASHED)
            ->build();
        $footerStyle = (new StyleBuilder())
            ->setFontBold()
            //->setFontItalic()
            ->setFontSize(12)
            ->setFontColor(Color::BLACK)
            ->setShouldWrapText()
            ->setBackgroundColor(Color::toARGB("EBF1DE"))
            ->setBorder($border)
            ->build();

//        $ews->setCellValue('A1', 'ID'); // Sets cell 'a1' to value 'ID
//        $ews->setCellValue('B1', 'First Name');
//        $ews->setCellValue('C1', 'Last Name');
//        $ews->setCellValue('D1', 'Medical Degree');
//        $ews->setCellValue('E1', 'Medical School');
//        $ews->setCellValue('F1', 'Residency Institution');
//        $ews->setCellValue('G1', 'References');
//        $ews->setCellValue('H1', 'Interview Score');
//        $ews->setCellValue('I1', 'Interview Date');
//
//        $ews->setCellValue('J1', 'Interviewer');
//        $ews->setCellValue('K1', 'Date');
//        $ews->setCellValue('L1', 'Academic Rank');
//        $ews->setCellValue('M1', 'Personality Rank');
//        $ews->setCellValue('N1', 'Potential Rank');
//        $ews->setCellValue('O1', 'Total Rank');
//        $ews->setCellValue('P1', 'Language Proficiency');
//        $ews->setCellValue('Q1', 'Comments');
//        $writer->addRowWithStyle(
//            [`
//                'ID',                           //0 - A
//                'First Name',                   //1 - B
//                'Last Name',                    //2 - C
//                'Start Year',                   //3 - D
//                'Medical Degree',               //4 - E
//                'Medical School',               //5 - F
//                'Residency Institution',        //6 - G
//                'References',                   //7 - H
//                'Interview Score',              //8 - I
//                'Interview Date',               //9 - J
//                'Interviewer',                  //10 - K
//                'Date',                         //11 - L
//                'Academic Rank',                //12 - M
//                'Personality Rank',             //13 - N
//                'Potential Rank',               //14 - O
//                'Total Rank',                   //15 - P
//                'Language Proficiency',         //16 - Q
//                'Comments',                     //17 - R
//            ],
//            $headerStyle
//        );
        $spoutRow = WriterEntityFactory::createRowFromArray(
            [
                'ID',                           //0 - A
                'First Name',                   //1 - B
                'Last Name',                    //2 - C
                'Start Year',                   //3 - D
                'Medical Degree',               //4 - E
                'Medical School',               //5 - F
                'Residency Institution',        //6 - G
                'References',                   //7 - H

                'Visa Status',                  //8 - I
                'Country of Citizenship',       //9 - J

                'Interview Score',              //10 - K
                'Interview Date',               //11 - L

                'Interviewer',                  //12 - M
                'Date',                         //13 - N
                'Academic Score',               //14 - O
                'Personality Score',            //15 - P
                'Overall Potential Score',      //16 - Q
                'Total Score',                  //17 - R
                'Language Proficiency',         //18 - S
                'Comments',                     //19 - T
            ],
            $headerStyle
        );
        $writer->addRow($spoutRow);

        //$row = 2;

        foreach( explode("-",$fellappids) as $fellappId ) {

            $fellapp = $this->em->getRepository(FellowshipApplication::class)->find($fellappId);
            if( !$fellapp ) {
                continue;
            }

            //check if author can have access to view this applicant
            //user who has the same fell type can view or edit
            if( $this->hasFellappPermission($author,$fellapp) == false ) {
                continue; //skip this applicant because the current user does not permission to view this applicant
            }

            $data = array();

            //$ews->setCellValue('A'.$row, $fellapp->getId());
            $data[0] = $fellapp->getId();

            //$ews->setCellValue('B'.$row, $fellapp->getUser()->getFirstNameUppercase());
            $data[1] = $fellapp->getUser()->getFirstNameUppercase();

            //$ews->setCellValue('C'.$row, $fellapp->getUser()->getLastNameUppercase());
            $data[2] = $fellapp->getUser()->getLastNameUppercase();

            $startDate = $fellapp->getStartDate();
            if( $startDate ) {
                $data[3] = $startDate->format('Y');
            }

            //Medical Degree
            //$ews->setCellValue('D'.$row, $fellapp->getDegreeByTrainingTypeName('Medical'));
            $data[4] = $fellapp->getDegreeByTrainingTypeName('Medical');

            //Medical School
            //$ews->setCellValue('E'.$row, $fellapp->getSchoolByTrainingTypeName('Medical'));
            $data[5] = $fellapp->getSchoolByTrainingTypeName('Medical');

            //Residency Institution
            //$ews->setCellValue('F'.$row, $fellapp->getSchoolByTrainingTypeName('Residency'));
            $data[6] = $fellapp->getSchoolByTrainingTypeName('Residency');

            //References
            //$ews->setCellValue('G'.$row, $fellapp->getAllReferences());
            $data[7] = $fellapp->getAllReferences();

            //Visa Status and Country of Citizenship
            $visaStatusesArr = [];
            $countriesArr = [];
            $citizenships = $fellapp->getCitizenships();
            foreach($citizenships as $citizenship) {
                $visaStatusesArr[] = $citizenship->getVisa();
                $countriesArr[] = $citizenship->getCountry();
            }
            $visaStatusStr = implode(', ', array_filter($visaStatusesArr));
            $countryStr = implode(', ', array_filter($countriesArr));
            $data[8] = $visaStatusStr;
            $data[9] = $countryStr;

            //Interview Score
            $totalScore = "";
            if( $fellapp->getInterviewScore() ) {
                $totalScore = $fellapp->getInterviewScore();
            }
            //$ews->setCellValue('H'.$row, $totalScore );
            $data[10] = $totalScore;

            //Interview Date
            //$ews->setCellValue('I'.$row, $transformer->transform($fellapp->getInterviewDate()));
            $data[11] = $transformer->transform($fellapp->getInterviewDate());

            //$writer->addRowWithStyle($data,$requestStyle);
            $spoutRow = WriterEntityFactory::createRowFromArray($data, $requestStyle);
            $writer->addRow($spoutRow);

            $allTotalRanks = 0;
            $interviewers = $fellapp->getInterviews();

            foreach( $interviewers as $interview ) {

                $data = array();
                $data[0] = null;
                $data[1] = null;
                $data[2] = null;
                $data[3] = null;
                $data[4] = null;
                $data[5] = null;
                $data[6] = null;
                $data[7] = null;
                $data[8] = null;
                $data[9] = null;
                $data[10] = null;
                $data[11] = null;

                //Interviewer
                if( $interview->getInterviewer() ) {
                    //$ews->setCellValue('J'.$row, $interview->getInterviewer()->getUsernameOptimal());
                    $data[12] = $interview->getInterviewer()->getUsernameOptimal();
                } else {
                    $data[12] = null;
                }

                //Date
                //$ews->setCellValue('K'.$row, $transformer->transform($interview->getInterviewDate()));
                $data[13] = $transformer->transform($interview->getInterviewDate());

                //Academic Rank
                if( $interview->getAcademicRank() ) {
                    //$ews->setCellValue('L'.$row, $interview->getAcademicRank()->getValue());
                    $data[14] = $interview->getAcademicRank()->getValue();
                } else {
                    $data[14] = null;
                }

                //Personality Rank
                if( $interview->getPersonalityRank() ) {
                    //$ews->setCellValue('M'.$row, $interview->getPersonalityRank()->getValue());
                    $data[15] = $interview->getPersonalityRank()->getValue();
                } else {
                    $data[15] = null;
                }

                //Potential Rank
                if( $interview->getPotentialRank() ) {
                    //$ews->setCellValue('N'.$row, $interview->getPotentialRank()->getValue());
                    $data[16] = $interview->getPotentialRank()->getValue();
                } else {
                    $data[16] = null;
                }

                //Total Rank
                //$ews->setCellValue('O'.$row, $interview->getTotalRank());
                $data[17] = $interview->getTotalRank();
                $allTotalRanks = $allTotalRanks + $interview->getTotalRank();

                //Language Proficiency
                if( $interview->getLanguageProficiency() ) {
                    //$ews->setCellValue('P'.$row, $interview->getLanguageProficiency()->getName());
                    $data[18] = $interview->getLanguageProficiency()->getName();
                } else {
                    $data[18] = null;
                }

                //Comments
                //$ews->setCellValue('Q'.$row, $interview->getComment());
                $data[19] = $interview->getComment();

                //$writer->addRowWithStyle($data,$requestStyle);
                $spoutRow = WriterEntityFactory::createRowFromArray($data, $requestStyle);
                $writer->addRow($spoutRow);

            } //for each interview

            //space in case if there is no interviewers
            if( count($fellapp->getInterviews()) == 0 ) {
                //$row++;
            }

            if( count($interviewers) == 0 ) {
                $allTotalRanks = "N/A";
                $totalScore = "N/A";
            }

            $data = array();

            //All Total Ranks:
            //$ews->setCellValue('A'.$row, "All Total Ranks:");
            $data[0] = "All Total Scores:";

            //$ews->setCellValue('B'.$row, $allTotalRanks);
            $data[1] = $allTotalRanks;

            //$writer->addRowWithStyle($data, $footerStyle);
            $spoutRow = WriterEntityFactory::createRowFromArray($data, $footerStyle);
            $writer->addRow($spoutRow);

            //Avg Rank:
            $data = array();
            //$row++;
            //$ews->setCellValue('A'.$row, "Avg Rank:");
            $data[0] = "Avg Score:";
            //$ews->setCellValue('B'.$row, $totalScore);
            $data[1] = $totalScore;
            //$writer->addRowWithStyle($data, $footerStyle);
            $spoutRow = WriterEntityFactory::createRowFromArray($data, $footerStyle);
            $writer->addRow($spoutRow);


            //$row = $row + 2;
        }

        $writer->close();
    }

    public function createApplicantListZip($fellappIds,$fileName) {
        $author = $this->security->getUser();

        // Create a temporary zip file
        $tempZipPath = tempnam(sys_get_temp_dir(), 'fellapp_') . '.zip';
        $zip = new \ZipArchive();

        if ($zip->open($tempZipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            throw new \Exception('Cannot create zip file');
        }

        foreach (explode("-", $fellappIds) as $fellappId) {
            $fellapp = $this->em->getRepository(FellowshipApplication::class)->find($fellappId);
            if (!$fellapp) {
                continue;
            }

            // Check if author can have access to view this applicant
            if ($this->hasFellappPermission($author, $fellapp) == false) {
                continue; // Skip this applicant because the current user does not have permission
            }

            // Build folder path: Institution - Department > Fellowship Program Specialty > Start Year > LastName FirstName (Application ID)
            $folderPath = $this->buildApplicantFolderPath($fellapp);
            //exit('$folderPath='.$folderPath);

            // Add files to zip
            $this->addApplicantFilesToZip($zip, $fellapp, $folderPath);
        }

        $zip->close();

        // Send zip file to browser
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="' . $fileName . '"');
        header('Content-Length: ' . filesize($tempZipPath));
        header('Expires: 0');
        header('Cache-Control: must-revalidate');
        header('Pragma: public');

        readfile($tempZipPath);

        // Clean up temporary file
        unlink($tempZipPath);

        exit();
    }

    /**
     * Build folder path for applicant in zip file
     * Format: InstDept > Specialty > Year > LastName FirstName (ID)
     * Uses short names to avoid Windows MAX_PATH (260 char) limit
     */
    private function buildApplicantFolderPath($fellapp) {
        $parts = [];

        // Institution - Department (shortened)
        $institutionDept = $this->getInstitutionDepartmentShortString($fellapp);
        if ($institutionDept) {
            //echo '$institutionDept='.$institutionDept."<br>";
            $parts[] = $this->sanitizeFolderName($institutionDept, 50);
        }

        // Fellowship Program Specialty (shortened)
        $specialty = $this->getFellowshipSpecialtyString($fellapp);
        if ($specialty) {
            $parts[] = $this->sanitizeFolderName($specialty, 40);
        }

        // Start Year
        $startDate = $fellapp->getStartDate();
        if ($startDate) {
            $parts[] = $startDate->format('Y');
        } else {
            $parts[] = 'Unknown';
        }

        // LastName FirstName (ID) - shorter format
        $user = $fellapp->getUser();
        $lastName = $this->sanitizeFolderName($user->getLastName(), 30);
        $firstName = $this->sanitizeFolderName($user->getFirstName(), 20);
        $applicantName = $lastName . ' ' . $firstName . ' (' . $fellapp->getId() . ')';
        $parts[] = $applicantName;

        // Use forward slashes for ZIP format (more compatible, avoids Windows path issues)
        return implode('/', $parts);
    }

    /**
     * Sanitize folder name: remove invalid chars and truncate if too long
     */
    private function sanitizeFolderName($name, $maxLength = 50) {
        if (!$name) {
            return 'Unknown';
        }

        // Remove invalid characters for Windows folders
        $invalidChars = ['<', '>', ':', '"', '/', '\\', '|', '?', '*'];
        $name = str_replace($invalidChars, '_', $name);

        // Trim whitespace
        $name = trim($name);

        // Truncate if too long
        if (strlen($name) > $maxLength) {
            $name = substr($name, 0, $maxLength - 3) . '...';
        }

        return $name;
    }

    /**
     * Get Institution - Department string (full)
     */
    private function getInstitutionDepartmentString($fellapp) {
        $fellowshipSubspecialty = $fellapp->getFellowshipSubspecialty();
        if ($fellowshipSubspecialty && $fellowshipSubspecialty->getInstitution()) {
            $institution = $fellowshipSubspecialty->getInstitution();
            $institutionName = $institution->getTreeRootAbbreviationChildName(' ');
            if ($institutionName) {
                return $institutionName;
            }
        }

        // Try to get from GlobalFellowshipSpecialty
        $globalSpecialty = $fellapp->getGlobalFellowshipSpecialty();
        if ($globalSpecialty && $globalSpecialty->getInstitution()) {
            $institution = $globalSpecialty->getInstitution();
            $institutionName = $institution->getTreeRootAbbreviationChildName(' ');
            if ($institutionName) {
                return $institutionName;
            }
        }

        return 'Unknown Institution';
    }

    /**
     * Get shortened Institution - Department string
     */
    private function getInstitutionDepartmentShortString($fellapp) {
        $fellowshipSubspecialty = $fellapp->getFellowshipSubspecialty();
        //echo '$fellowshipSubspecialty='.$fellowshipSubspecialty.'<br>';
        if ($fellowshipSubspecialty && $fellowshipSubspecialty->getInstitution()) {
            $institution = $fellowshipSubspecialty->getInstitution();
            // Use abbreviation if available, otherwise use short name
            $abbr = $institution->getAbbreviation();
            if ($abbr) {
                return $abbr;
            }
            // Use name only (not full tree path)
            return $institution->getName();
        }

        // Try to get from GlobalFellowshipSpecialty
        $globalSpecialty = $fellapp->getGlobalFellowshipSpecialty();
        //echo '$globalSpecialty='.$globalSpecialty.'<br>';
        if ($globalSpecialty && $globalSpecialty->getInstitution()) {
            $institution = $globalSpecialty->getInstitution();
            $abbr = $institution->getAbbreviation();
            if ($abbr) {
                return $abbr;
            }
            return $institution->getName();
        }

        //return 'Unknown';
        return 'Your Department';
    }

    /**
     * Get Fellowship Specialty string
     */
    private function getFellowshipSpecialtyString($fellapp) {
        $fellowshipSubspecialty = $fellapp->getFellowshipSubspecialty();
        if ($fellowshipSubspecialty) {
            return $fellowshipSubspecialty->getName();
        }

        $globalSpecialty = $fellapp->getGlobalFellowshipSpecialty();
        if ($globalSpecialty) {
            return $globalSpecialty->getName();
        }

        return 'Unknown Specialty';
    }

    /**
     * Add applicant files to zip
     */
    private function addApplicantFilesToZip($zip, $fellapp, $folderPath) {
        // Track used filenames to avoid collisions within the same folder
        $usedFileNames = [];

        // 1. Add latest PDF from form reports
        $formReports = $fellapp->getFormReports();
        if (count($formReports) > 0) {
            $latestReport = $formReports->last();
            $this->addDocumentToZip($zip, $latestReport, $folderPath, $usedFileNames);
        }

        // 2. Add photos/avatars
        $avatars = $fellapp->getAvatars();
        foreach ($avatars as $avatar) {
            $this->addDocumentToZip($zip, $avatar, $folderPath, $usedFileNames);
        }

        // 3. Add reference letters
        $references = $fellapp->getReferences();
        foreach ($references as $reference) {
            $refLetters = $reference->getDocuments();
            foreach ($refLetters as $letter) {
                $this->addDocumentToZip($zip, $letter, $folderPath, $usedFileNames);
            }
        }

        // 4. Add other documents (CVs, cover letters, etc.)
        $cvs = $fellapp->getCvs();
        foreach ($cvs as $cv) {
            $this->addDocumentToZip($zip, $cv, $folderPath, $usedFileNames);
        }

        $coverLetters = $fellapp->getCoverLetters();
        foreach ($coverLetters as $coverLetter) {
            $this->addDocumentToZip($zip, $coverLetter, $folderPath, $usedFileNames);
        }

        // Add any other documents
        $documents = $fellapp->getDocuments();
        foreach ($documents as $document) {
            $this->addDocumentToZip($zip, $document, $folderPath, $usedFileNames);
        }
    }

    /**
     * Add a single document to zip file using original filename
     */
    private function addDocumentToZip($zip, $document, $folderPath, &$usedFileNames) {
        if (!$document) {
            return;
        }

        $filePath = $document->getFullServerPath();
        if (!$filePath || !file_exists($filePath)) {
            return;
        }

        // Get original filename
        $originalFileName = $document->getOriginalname();
        if (!$originalFileName) {
            $originalFileName = $document->getUniquename();
        }

        $cleanFileName = preg_replace([
            '/Without-Attachments-/',                 // remove Without-Attachments-
            '/-generated-on-\d{2}-\d{2}-\d+/',        // remove generated-on-03-18-2
            '/-at-[A-Za-z0-9-]+-(am|pm)_UTC/',        // remove at-09-15-18-pm_UTC or am
            '/-Fellowship-Application/'                // remove Fellowship-Application
        ], '', $originalFileName);

        // Truncate filename if too long (max 100 chars including extension)
        $cleanFileName = $this->truncateFileName($cleanFileName, 70, null);
        //echo '$cleanFileName='.$cleanFileName.'<br>';

        // Handle duplicate filenames by adding a numeric prefix
        $finalFileName = $cleanFileName;
        $counter = 1;
        while (in_array($finalFileName, $usedFileNames)) {
            $pathInfo = pathinfo($cleanFileName);
            $extension = isset($pathInfo['extension']) ? '.' . $pathInfo['extension'] : '';
            $finalFileName = $pathInfo['filename'] . '_' . $counter . $extension;
            $counter++;
        }
        //exit('$finalFileName='.$finalFileName);
        $usedFileNames[] = $finalFileName;

        // Use forward slash for ZIP internal paths (more compatible with all systems)
        $zipPath = $folderPath . '/' . $finalFileName;
        $zip->addFile($filePath, $zipPath);
    }

    /**
     * Truncate filename to max length while preserving extension
     */
    private function truncateFileName($fileName, $maxLength = 100, $endstr='...') {
        if (strlen($fileName) <= $maxLength) {
            return $fileName;
        }

        $pathInfo = pathinfo($fileName);
        $extension = isset($pathInfo['extension']) ? '.' . $pathInfo['extension'] : '';
        $baseName = $pathInfo['filename'];

        // Reserve space for extension and ellipsis
        $maxBaseLength = $maxLength - strlen($extension) - 3; // 3 for "..."

        if ($maxBaseLength < 10) {
            // If extension is very long, just truncate the whole thing
            return substr($fileName, 0, $maxLength - 3) . $endstr;
        }

        return substr($baseName, 0, $maxBaseLength) . $endstr . $extension;
    }

    public function createInterviewApplicantList( $fellappids ) {

        $author = $this->security->getUser();

        $fellapps = array();

        foreach( explode("-",$fellappids) as $fellappId ) {

        //process.py script: replaced namespace by ::class: ['AppFellAppBundle:FellowshipApplication'] by [FellowshipApplication::class]
            $fellapp = $this->em->getRepository(FellowshipApplication::class)->find($fellappId);
            if( !$fellapp ) {
                continue;
            }

            //check if author can have access to view this applicant
            //user who has the same fell type can view or edit
            if( $this->hasFellappPermission($author,$fellapp) == false ) {
                continue; //skip this applicant because the current user does not permission to view this applicant
            }

            //only include the people who have an interview date (not the status of the interviewer)
            if( !$fellapp->getInterviewDate() ) {
                continue;
            }

            $fellapps[] = $fellapp;
        }

        //exit("ids=".$fellappids);
        return $fellapps;
    }

    //create a new role (if not existed)
    //$subspecialtyType - entity
    public function createOrEnableFellAppRoleGroup( $subspecialtyType, $institution=null, $testing=false ) {
        $msg = "";
        $count = 0;
        $countInt = 1;

        $logger = $this->container->get('logger');
        $logger->notice("createOrEnableFellAppRoleGroup: start. subspecialtyType=$subspecialtyType, institution=$institution");

        $role = $this->createOrEnableFellAppRole($subspecialtyType,"INTERVIEWER",$institution,$testing);
        if( $role ) {
            $msg = $msg . " INTERVIEWER role has been created/enabled.";
            $count = $count + $countInt;
        }

        $role = $this->createOrEnableFellAppRole($subspecialtyType,"COORDINATOR",$institution,$testing);
        if( $role ) {
            $msg = $msg . " COORDINATOR role has been created/enabled.";
            $count = $count + $countInt;
        }

        $role = $this->createOrEnableFellAppRole($subspecialtyType,"DIRECTOR",$institution,$testing);
        if( $role ) {
            $msg = $msg . " DIRECTOR role has been created/enabled for $subspecialtyType";
            $count = $count + $countInt;
        }

        $logger->notice("createOrEnableFellAppRoleGroup: finished. msg=$msg, count=$count");

        return ['msg' => $msg, 'count' => $count];
    }

    //$roleType: string (INTERVIEWER, COORDINATOR, DIRECTOR)
    //name: ROLE_FELLAPP_DIRECTOR_WCM_BREASTPATHOLOGY
    //alias: Fellowship Program Interviewer WCMC Breast Pathology
    //Description: Access to specific Fellowship Application type as Interviewer
    //site: fellapp
    //Institution: WCM
    //FellowshipSubspecialty: Breast Pathology
    //Permissions: Create a New Fellowship Application, Modify a Fellowship Application, Submit an interview evaluation
    public function createOrEnableFellAppRole( $subspecialtyType, $roleType, $institution=null, $testing=false ) {
        $em = $this->em;
        $user = $this->security->getUser();
        $userSecUtil = $this->container->get('user_security_utility');
        $logger = $this->container->get('logger');
        $logger->notice("createOrEnableFellAppRole: start. subspecialtyType=$subspecialtyType, roleType=$roleType");

        $site = $em->getRepository(SiteList::class)->findOneByAbbreviation('fellapp');

        $count = 0;

        //1) name: ROLE_FELLAPP_DIRECTOR_WCM_BREASTPATHOLOGY
        //get ROLE NAME: Pathology Informatics => PATHOLOGYINFORMATCS
        $roleNameBase = str_replace(" ","",$subspecialtyType->getName()); //BREAST PATHOLOGY -> BREASTPATHOLOGY
        $roleNameBase = strtoupper($roleNameBase); //Uppercase BREASTPATHOLOGY
        //echo "roleNameBase=$roleNameBase<br>";

        //create Director role
        //$roleName = "ROLE_FELLAPP_".$roleType."_".$roleNameBase; //ROLE_FELLAPP_DIRECTOR_BREASTPATHOLOGY

        if( !$institution ) {
            $institution = $subspecialtyType->getInstitution();
        }
        $institutionAbbreviation = $this->getNameInstitution($subspecialtyType);
        if( !$institutionAbbreviation ) {
            $logger->notice('createOrEnableFellAppRole: Create role without institution. institutionAbbreviation not found by subspecialtyType=['.$subspecialtyType.']');
            //throw new EntityNotFoundException(
            //    'createOrEnableFellAppRole: institutionAbbreviation not found by subspecialtyType=['.$subspecialtyType.']'
            //);
        } else {
            $logger->notice('createOrEnableFellAppRole: Create role with institutionAbbreviation=['.$institutionAbbreviation.'], $subspecialtyType='.$subspecialtyType);
        }

        if( $institutionAbbreviation ) {
            //exit('createOrEnableFellAppRole: Add institution $institutionAbbreviation='.$institutionAbbreviation);
            $roleName = "ROLE_FELLAPP_".$roleType."_".$institutionAbbreviation.'_'.$roleNameBase; //ROLE_FELLAPP_DIRECTOR_WCM_BREASTPATHOLOGY
        } else {
            $roleName = "ROLE_FELLAPP_".$roleType.'_'.$roleNameBase; //ROLE_FELLAPP_DIRECTOR_BREASTPATHOLOGY
        }
        $logger->notice('createOrEnableFellAppRole: Create roleName=['.$roleName.'] for $subspecialtyType='.$subspecialtyType);

        //echo "1 roleName=$roleName<br>";
        $role = $em->getRepository(Roles::class)->findOneByName($roleName);
        $logger->notice("createOrEnableFellAppRole: roleName=$roleName, found role=$role");

//        if( !$role ) {
//            $roleNameLegacy = "ROLE_FELLAPP_".$roleType."_WCM_".$roleNameBase; //check legacy role name
//            //echo "2 roleName=$roleName<br>";
//            $role = $em->getRepository(Roles::class)->findOneByName($roleNameLegacy);
//        }
//        //echo "##### createOrEnableFellAppRole: role=[".$role."] #####<br>";
//        $logger->notice("createOrEnableFellAppRole: found role by _WCM_, role=$role");

//        //////////// 1 testing ////////////////
//        $role = $em->getRepository(Roles::class)->findOneByName($roleName);
//        $permissions = $role->getPermissions();
//        echo "<br>######### 1 ###########<br>";
//        foreach($permissions as $permission) {
//            echo "Permission object. ID=".$permission->getId()."<br>";
//        }
//        $permission = $permissions[0];
//        $permMsg =  "1 createOrEnableFellAppRole: $roleName: permission count=".count($permissions).", testing.<br>".
//            "permission: ID=".$permission->getId().
//            ", PermissionList: getPermission()->getId=".$permission->getPermission()->getId().
//            ", <br>PermissionList: getPermission()->getName=".$permission->getPermission()->getName()."<br>";
//        if( $permission->getPermission()->getPermissionObjectList() ) {
//            $permMsg = $permMsg . ", PermissionObjectList: object ID=".$permission->getPermission()->getPermissionObjectList()->getId().
//            ", PermissionObjectList: object name=".$permission->getPermission()->getPermissionObjectList()->getName()."<br>".
//            ", PermissionObjectList: action name=".$permission->getPermission()->getPermissionActionList()->getName()."<br>";
//        } else {
//            $permMsg = $permMsg . " <br> PermissionObjectList does not exists!!!!!!! <br>";
//        }
//        echo $permMsg;
//        $logger->notice($permMsg);
//        //////////// EOF 1 testing ////////////////

        if( !$role ) {
            $roleTypeStr = ucfirst(strtolower($roleType));
            //exit('1: '.$roleTypeStr);
            $logger->notice("createOrEnableFellAppRole: create a new role. roleName=$roleName");

            $role = new Roles();
            $role = $userSecUtil->setDefaultList($role, null, $user, $roleName);
            //$role->setAlias('Fellowship Program '.$roleTypeStr.' WCM ' . $subspecialtyType->getName());
            $role->setAlias('Fellowship Program ' . $roleTypeStr . ' ' . $institutionAbbreviation . ' ' . $subspecialtyType->getName());
            $role->setDescription('Access to specific Fellowship Application type as '.$roleTypeStr);
            $role->addSite($site);
            if( $institution ) {
                $role->setInstitution($institution);
            }

            if( $subspecialtyType instanceof FellowshipSubspecialty ) {
                $role->setFellowshipSubspecialty($subspecialtyType);
            }

            if( $roleType == "INTERVIEWER" ) {
                $role->setLevel(30);
                $count = $count + $userSecUtil->checkAndAddPermissionToRole($role,"Submit an interview evaluation","Interview","create");
            }

            if( $roleType == "COORDINATOR" ) {
                $role->setLevel(40);
                $count = $count + $userSecUtil->checkAndAddPermissionToRole($role,"Create a New Fellowship Application","FellowshipApplication","create");
                $count = $count + $userSecUtil->checkAndAddPermissionToRole($role,"Modify a Fellowship Application","FellowshipApplication","update");
            }

            if( $roleType == "DIRECTOR" ) {
                $role->setLevel(50);
                $count = $count + $userSecUtil->checkAndAddPermissionToRole($role,"Create a New Fellowship Application","FellowshipApplication","create");
                $count = $count + $userSecUtil->checkAndAddPermissionToRole($role,"Modify a Fellowship Application","FellowshipApplication","update");
            }

            if( $count > 0 && !$testing ) {
                $em->persist($role);
                $em->flush();
            }

        } else {
            //Update role
            $logger->notice("createOrEnableFellAppRole: update role $role");
            $changed = false;

            //$updateRolePermission = false;
            $updateRolePermission = true;
            if( $updateRolePermission ) {
                if ($roleType == "INTERVIEWER") {
                    $role->setLevel(30);
                    $countPermission = $userSecUtil->checkAndAddPermissionToRole($role, "Submit an interview evaluation", "Interview", "create", true);
                    if ($countPermission > 0) {
                        $count = $count + $countPermission;
                        $changed = true;
                    }
                    //$count = $count + $userSecUtil->checkAndAddPermissionToRole($role,"Submit an interview evaluation","Interview","create",true);
                }

                if ($roleType == "COORDINATOR") {
                    $role->setLevel(40);
                    $countPermission = $userSecUtil->checkAndAddPermissionToRole($role, "Create a New Fellowship Application", "FellowshipApplication", "create", true);
                    //echo "after checkAndAddPermissionToRole for $roleType, countPermission=$countPermission <br>";
                    if ($countPermission > 0) {
                        $count = $count + $countPermission;
                        $changed = true;
                    }
                    $countPermission = $userSecUtil->checkAndAddPermissionToRole($role, "Modify a Fellowship Application", "FellowshipApplication", "update", true);
                    //echo "after checkAndAddPermissionToRole for $roleType, countPermission=$countPermission <br>";
                    if ($countPermission > 0) {
                        $count = $count + $countPermission;
                        $changed = true;
                    }
                }

                if ($roleType == "DIRECTOR") {
                    $role->setLevel(50);
                    $countPermission = $userSecUtil->checkAndAddPermissionToRole($role, "Create a New Fellowship Application", "FellowshipApplication", "create", true);
                    //echo "after checkAndAddPermissionToRole for $roleType, countPermission=$countPermission <br>";
                    if ($countPermission > 0) {
                        $count = $count + $countPermission;
                        $changed = true;
                    }
                    $countPermission = $userSecUtil->checkAndAddPermissionToRole($role, "Modify a Fellowship Application", "FellowshipApplication", "update", true);
                    //echo "after checkAndAddPermissionToRole for $roleType, countPermission=$countPermission <br>";
                    if ($countPermission > 0) {
                        $count = $count + $countPermission;
                        $changed = true;
                    }
                }
            }

            //Make sure the fellowship is assigned to this role
            if( !$role->getFellowshipSubspecialty() ) {
                $role->setFellowshipSubspecialty($subspecialtyType);
                $changed = true;
                $logger->notice("createOrEnableFellAppRole: setFellowshipSubspecialty for role $role");
            }
            //echo "fellapp specialty=".$role->getFellowshipSubspecialty()."; role=".$role."<br>";
            //exit('createOrEnableFellAppRole: after check update role for '.$subspecialtyType);

            $roleType = $role->getType();
            //exit('2: '.$roleType);
            if( $roleType != 'default' && $roleType != 'user-added' ) {
                $role->setType('default');
                $changed = true;
            }

            //echo "count=$count, changed=$changed, testing=$testing <br>";
            //$testing = true;
            if( $changed ) {
                $logger->notice("createOrEnableFellAppRole: changed. Before persist and flush role $role");
                if( !$testing ) {
                    $logger->notice("createOrEnableFellAppRole: persist and flush role $role");
                    //echo "createOrEnableFellAppRole: new specialty=[".$role->getFellowshipSubspecialty()."]<br>";
                    //$em->persist($role);
                    $em->persist($role);
                    $em->flush();
                    //echo "$role: persist and flush>br>";
                }
                $count++;
            }
        } //if else

//        //////////// testing ////////////////
//        $role = $em->getRepository(Roles::class)->findOneByName($roleName);
//        $permissions = $role->getPermissions();
//        echo "<br>######## 2 ############<br>";
//        foreach($permissions as $permission) {
//            echo "Permission object. ID=".$permission->getId()."<br>";
//        }
//        $permission = $permissions[0];
//        $permMsg =  "2 createOrEnableFellAppRole: $roleName: permission count=".count($permissions).", testing.<br>".
//            "permission: ID=".$permission->getId().
//            ", PermissionList: getPermission()->getId=".$permission->getPermission()->getId().
//            ", <br>PermissionList: getPermission()->getName=".$permission->getPermission()->getName()."<br>";
//        if( $permission->getPermission()->getPermissionObjectList() ) {
//            $permMsg = $permMsg . "<br> PermissionObjectList: object ID=".$permission->getPermission()->getPermissionObjectList()->getId().
//                ", PermissionObjectList: object name=".$permission->getPermission()->getPermissionObjectList()->getName()."<br>".
//                ", PermissionObjectList: action name=".$permission->getPermission()->getPermissionActionList()->getName()."<br>";
//        } else {
//            $permMsg = $permMsg . " <br> PermissionObjectList does not exists!!!!!!! <br>";
//        }
//        echo $permMsg;
//        $logger->notice($permMsg);
//
//        $permission = $em->getRepository(PermissionList::class)->findOneByName("Create a New Fellowship Application");
//        $logger->notice("createOrEnableFellAppRole: testing.".", permission=".$permission->getId());
//        $logger->notice("createOrEnableFellAppRole: testing.".", PermissionObjectList=".$permission->getPermissionObjectList());
//        $logger->notice("createOrEnableFellAppRole: testing.".", PermissionActionList=".$permission->getPermissionActionList());

        $logger->notice("createOrEnableFellAppRole: finished. count=$count");
        //return $count;
        return $role;
    }

    //WCM fellowship specialties
    public function getFellowshipTypesStrArr() {
        $fellowshipSubspecialtyArr = [
            //"Blood Banking and Transfusion Medicine",
            "Clinical Chemistry",                       //ok
            "Clinical Informatics",                     //ok
            "Cytopathology",                            //ok
            "Gastrointestinal Pathology",               //ok
            //"Dermatopathology",
            //"Genitourinary and Renal Pathology",
            "Genitourinary Pathology",                  //ok
            "Renal Pathology",                          //ok
            //"Gynecologic and Breast Pathology",
            "Breast Pathology",                         //ok
            "Gynecologic Pathology",                    //ok
            //"Head and Neck Pathology",
            "Hematopathology",                          //ok
            //"Histocompatibility and Immunogenetics",
            //"Laboratory Genetics and Genomics",
            //"Liver and GI Pathology",
            //"Medical and Public Health Microbiology",
            "Molecular Genetic Pathology",              //ok
            //"Neuropathology",
            //"Pediatric Pathology",
            //"Surgical Pathology"
        ];
        return $fellowshipSubspecialtyArr;
    }
    //Washu has separated name list
    public function getFellowshipTypesWahsuStrArr() {
        $fellowshipSubspecialtyArr = [
            "Blood Banking and Transfusion Medicine",
            "Clinical Chemistry",
            //"Clinical Informatics",
            "Cytopathology",
            //"Gastrointestinal Pathology",
            "Dermatopathology",
            "Genitourinary and Renal Pathology",
            //"Genitourinary Pathology",
            //"Renal Pathology",
            "Gynecologic and Breast Pathology",
            //"Breast Pathology",
            //"Gynecologic Pathology",
            "Head and Neck Pathology",
            "Hematopathology",
            "Histocompatibility and Immunogenetics",
            "Laboratory Genetics and Genomics",
            "Liver and GI Pathology",
            "Medical and Public Health Microbiology",
            "Molecular Genetic Pathology",
            "Neuropathology",
            "Pediatric Pathology",
            "Surgical Pathology"
        ];
        return $fellowshipSubspecialtyArr;
    }

    //assign ROLE_FELLAPP_WCM_INTERVIEWER corresponding to application
    public function assignFellAppAccessRoles($fellowshipSpecialty,$users,$roleSubstr) {

//        echo "assignFellAppAccessRoles: fellowshipSubspecialty (ID=".
//            $fellowshipSpecialty->getId().
//            ")=$fellowshipSpecialty; roleSubstr=$roleSubstr <br>"; //testing exit

        $fellappUtil = $this->container->get('fellapp_util');

        $roleEntity = null;
        $fellTypeRoles = $fellappUtil->getRolesByFellowshipSubspecialtyAndRolename($fellowshipSpecialty,$roleSubstr);
        //echo "interviewerFellTypeRoles=".count($fellTypeRoles)."<br>";
        foreach( $fellTypeRoles as $role ) {
            //echo "assignFellAppAccessRoles: $role ?= $roleSubstr <br>";
            if( strpos((string)$role,$roleSubstr) !== false ) {
                $roleEntity = $role;
                break;
            }
        }
        if( !$roleEntity ) {
//            exit('FellAppManagement: assignFellAppAccessRoles: Unable to find role by FellowshipSubspecialty=['.
//                $fellowshipSubspecialty.']'); //testing exit
//            throw new EntityNotFoundException(
//                'FellAppManagement: assignFellAppAccessRoles: Unable to find role by FellowshipSubspecialty=['.$fellowshipSubspecialty.']'
//            );

            //$subspecialtyType, $roleType, $institution=null, $testing=false
            $roleEntity = $fellappUtil->createOrEnableFellAppRole($fellowshipSpecialty,$roleSubstr);
            //exit('$roleEntity='.$roleEntity);
        }

        foreach( $users as $user ) {
            if( $user ) {
                //add specific interviewer role
                $user->addRole($roleEntity->getName());

            }
        }
    }

    //TODO: add this function to user's profile create/update. Maybe, find a more efficient way to sync (if user's role with fellapp changed).
    //When the role (i.e. coordinator) is added by editing the user's profile directly, this FellowshipSubspecialty object is not updated.
    //Synchronise the FellowshipSubspecialty's $coordinators, $directors, $interviewers with the user profiles based on the specific roles:
    //get all users with specific coordinator role and add them (if not added) to the $coordinators in the FellowshipSubspecialty object
    //$fellowshipTypes - list of FellowshipSubspecialty or GlobalFellowshipSpecialty
    public function synchroniseFellowshipSubspecialtyAndProfileRoles( $fellowshipTypes ) {
        //return null; //testing
        //echo "sync FellowshipSubspecialty count=".count($fellowshipTypes)."<br>";
        //iterate over all FellowshipSubspecialty objects
        foreach( $fellowshipTypes as $fellowshipSubspecialty ) {
            //$fellowshipType - Pain Medicine => ROLE_FELLAPP_DIRECTOR_WCM_PAINMEDICINE
            $this->synchroniseSingleFellowshipSubspecialtyAndProfileRoles($fellowshipSubspecialty,"_COORDINATOR_");
            $this->synchroniseSingleFellowshipSubspecialtyAndProfileRoles($fellowshipSubspecialty,"_DIRECTOR_");
            $this->synchroniseSingleFellowshipSubspecialtyAndProfileRoles($fellowshipSubspecialty,"_INTERVIEWER_");
        }
    }
    //$fellowshipSubspecialty - list of FellowshipSubspecialty or GlobalFellowshipSpecialty
    public function synchroniseSingleFellowshipSubspecialtyAndProfileRoles( $fellowshipSubspecialty, $roleName ) {
        //1) get all users with role ROLE_FELLAPP_DIRECTOR_WCM_PAINMEDICINE
        $users = $this->getUsersOfFellowshipSubspecialtyByRole($fellowshipSubspecialty,$roleName); //"_COORDINATOR_"

        //2) for each $coordinators in the FellowshipSubspecialty - check if this user exists in the coordinators, add if not.
        if( $roleName == "_COORDINATOR_" ) {
            $attachedUsers = $fellowshipSubspecialty->getCoordinators();
        }
        if( $roleName == "_DIRECTOR_" ) {
            $attachedUsers = $fellowshipSubspecialty->getDirectors();
        }
        if( $roleName == "_INTERVIEWER_" ) {
            $attachedUsers = $fellowshipSubspecialty->getInterviewers();
        }

        $modified = false;

        foreach( $users as $user ) {

            //Add user to FellowshipSubspecialty if user is not attached yet
            if( $user && !$attachedUsers->contains($user) ) {
                if( $roleName == "_COORDINATOR_" ) {
                    $fellowshipSubspecialty->addCoordinator($user);
                }
                if( $roleName == "_DIRECTOR_" ) {
                    $fellowshipSubspecialty->addDirector($user);
                }
                if( $roleName == "_INTERVIEWER_" ) {
                    $fellowshipSubspecialty->addInterviewer($user);
                }
                $modified = true;
            }

        }

        //Removing the role manually => remove user from $fellowshipSubspecialty: remove user from FellowshipSubspecialty if user does not have role
        //get coordinators => check if each coordinator has role => if not => remove this user from FellowshipSubspecialty
        $role = $this->getRoleByFellowshipSubspecialtyAndRolename($fellowshipSubspecialty,$roleName );
        //echo $roleName.": role=".$role."<br>";

        foreach( $attachedUsers as $user ) {
            if( !$user->hasRole($role) ) {
                //echo $roleName.": remove user=".$user."!!!!!!!!!!!!<br>";
                if ($roleName == "_COORDINATOR_") {
                    $fellowshipSubspecialty->removeCoordinator($user);
                }
                if ($roleName == "_DIRECTOR_") {
                    $fellowshipSubspecialty->removeDirector($user);
                }
                if ($roleName == "_INTERVIEWER_") {
                    $fellowshipSubspecialty->removeInterviewer($user);
                }
                $modified = true;
            }
        }


        if( $modified ) {
            //$this->em->persist($fellowshipSubspecialty);
            $this->em->flush($fellowshipSubspecialty);
        }
    }

    //compare original and final users => get removed users => for each removed user, remove the role
    //$roleName is a partial role name: _DIRECTOR_
    public function processRemovedUsersByFellowshipSetting( $fellowshipSubspecialty, $newUsers, $origUsers, $roleName ) {
        $diffUsers = $this->array_diff_assoc_true($newUsers->toArray(), $origUsers->toArray());
        $this->removeRoleFromUsers($diffUsers,$fellowshipSubspecialty,$roleName);
    }
    public function removeRoleFromUsers( $users, $fellowshipSubspecialty, $roleName ) {
        $role = $this->getRoleByFellowshipSubspecialtyAndRolename($fellowshipSubspecialty,$roleName );
        if( !$role ) {
            return null;
        }
        //echo $roleName.": role=".$role.", role id=".$role->getId()."<br>";
        foreach( $users as $user ) {
            //echo $roleName.": removeRole from user=".$user."<br>";
            $user->removeRole($role);
            $this->em->flush($user);
        }
        //exit('1111'); //testing
    }
    public function array_diff_assoc_true($array1, $array2)
    {
        //$diff1 = array_diff_assoc($array1,$array2);
        //$diff2 = array_diff_assoc($array2,$array1);
        $diff1 = array_diff($array1,$array2);
        $diff2 = array_diff($array2,$array1);

        //echo "diff1:<br>";
        //print_r($diff1);
        //echo "<br>diff2:<br>";
        //print_r($diff2);
        //echo "<br><br>";

        $res = array_merge( $diff1, $diff2 );
        $res = array_unique($res);

        //echo "res:<br>";
        //print_r($res);
        //echo "<br><br>";

        return $res;
    }
    public function printUsers( $users, $prefix=null ) {
        echo "###########$prefix############<br>";
        foreach( $users as $user ) {
            echo "$user <br>";
        }
        echo "######################<br><br>";
    }

    public function findInterviewByFellappAndUser( $fellapp, $user ) {
        $interviews = array();
        foreach($fellapp->getInterviews() as $interview) {
            $interviewer = $interview->getInterviewer();
            if( $interviewer && $user && $interviewer->getId() == $user->getId() ) {
                $interviews[] = $interview;
            }
        }
        return $interviews;
    }

    public function sendInterviewInvitationEmail( $fellapp, $subject, $body ) {
        $userSecUtil = $this->container->get('user_security_utility');
        $emailUtil = $this->container->get('user_mailer_utility');

        $user = $this->security->getUser();

        if( $user instanceof User) {
            //User OK - do nothing
        } else {
            $user = $userSecUtil->findSystemUser();
        }
        if( !$user ) {
            $user = $userSecUtil->findSystemUser();
        }

        $applicant = $fellapp->getUser();
        if( $applicant ) {
            $applicantEmail = $applicant->getSingleEmail();
        } else {
            return false;
        }

        $applicantFullName = $fellapp->getApplicantFullName();
        //$fellappType = $fellapp->getFellowshipSubspecialty()."";

        //get CCs: coordinators and directors
        $directorEmails = $this->getDirectorsOfFellAppEmails($fellapp);
        $coordinatorEmails = $this->getCoordinatorsOfFellAppEmails($fellapp);
        $ccResponsibleEmails = array_unique (array_merge ($coordinatorEmails, $directorEmails));

        //$logger = $this->container->get('logger');
        //$logger->notice("sendInterviewInvitationEmail: body=".json_encode($body));

        //TODO: Test the "Reply To" ($fromEmail in sendEmail) field value (... $body, $ccs, $fromEmail ...)
        $fromEmail = $userSecUtil->getSiteSettingParameter('fromInvitedInterview',$this->container->getParameter('fellapp.sitename'));
        if( !trim($fromEmail) ) {
            $fromEmail = NULL;
        }
        $replyToEmail = $userSecUtil->getSiteSettingParameter('replyToInvitedInterview',$this->container->getParameter('fellapp.sitename'));
        if( !trim($replyToEmail) ) {
            $replyToEmail = NULL;
        }

        $emailUtil->sendEmail(
            $applicantEmail,        //to $emails
            $subject,               //$subject
            $body,                  //$body
            $ccResponsibleEmails,   //$cc
            $fromEmail,             //$fromEmail
            null,                   //$attachmentData
            null,                   //$attachmentFilename
            $replyToEmail           //$replyToEmail
        );

        $msg = "Fellowship interview invitation email has been sent to " .
            $applicantFullName . " (".$applicantEmail.")" .
            "; CC: ".implode(", ",$ccResponsibleEmails) .
            "; replyTo: ".$replyToEmail;
        $eventMsg = $msg . "<br><br> Subject:<br>". $subject . "<br><br>Body:<br>" . $body;

        $userSecUtil->createUserEditEvent(
            $this->container->getParameter('fellapp.sitename'), //$sitename
            $eventMsg,                                          //$event message
            $user,                                              //user
            $fellapp,                                           //$subjectEntities
            null,                                               //$request
            "FellApp Interview Invitation Email Sent"          //$action
        );

        return true;
    }

    public function sendWithdrawnNotificationEmail( $fellapp, $reasonText, $previousStatusStr ) {
        //send out the following notification email to the
        // program director(s) associated with the program AND
        // coordinators associated with the program
        //Subject: FirstName LastName has withdrawn their fellowship application (ID XXX)
        //        for a [[FELLOWSHIP TYPE]] [[START YEAR]] position
        //Body: FirstName LastName has withdrawn their fellowship application
        //        (ID XXX) for a [[FELLOWSHIP TYPE]] [[START YEAR]]
        //        position at [[LOCAL INSTITUTION]] on MM-DD-YYYY at HH:MM.
        //        The applicant provided the following reason for withdrawing the applications: [].
        //        Applicant's contact information:
        //E-Mail: []
        //Phone: []
        //The preceding status of this application prior to withdrawal was "XXXX",
        // set by FirstName LastName on MM-DD-YYYY at HH:MM.

        $userSecUtil = $this->container->get('user_security_utility');
        $emailUtil = $this->container->get('user_mailer_utility');
        $user = $this->security->getUser();

        $applicantFullName = $fellapp->getApplicantFullName();

        $startDate = $fellapp->getStartDate();
        if( $startDate ) {
            $startDateStr = $fellapp->getStartDate()->format('Y');
        } else {
            $startDateStr = NULL;
        }

        $applicantEmail = '';
        $applicantPhone = '';
        $applicant = $fellapp->getUser();
        if( $applicant ) {
            $applicantEmail = $applicant->getSingleEmail();
            $applicantPhone = $applicant->getSinglePhone();
        }

//        $institution = $fellapp->getInstitution();
//        if( !$institution ) {
//
//        }

        $date = new \DateTime(); // now
        $formattedDate = $date->format('m-d-Y \a\t H:i');

        //Only fellowship sub specialty will be used, not global fellowship specialty
        $directorEmails = $this->getDirectorsOfFellAppEmails($fellapp);
        $coordinatorEmails = $this->getCoordinatorsOfFellAppEmails($fellapp);
        $toResponsibleEmails = array_unique (array_merge ($coordinatorEmails, $directorEmails));
        
        $emailSubject = "$applicantFullName has withdrawn their fellowship application (ID ".$fellapp->getId().")".
            " for a ". $fellapp->getAllFellowshipSpecialty(). //WCM Department of Pathology and Laboratory Medicine - Clinical Informatics
            " $startDateStr position";
        $emailBody =
            //$emailSubject . " at $institution on $formattedDate.
            $emailSubject . " on $formattedDate."."<br>". //$fellapp->getAllFellowshipSpecialty() has $institution string
            "The applicant provided the following reason for withdrawing the applications: $reasonText"."<br>".
            "Applicant's contact information:<br>".
            "E-Mail: $applicantEmail"."<br>".
            "Phone: $applicantPhone"."<br>".
            "The preceding status of this application prior to withdrawal was '$previousStatusStr'"
            //", set by FirstName LastName on MM-DD-YYYY at HH:MM."
            ;

        $emailUtil->sendEmail( $toResponsibleEmails, $emailSubject, $emailBody );

        $userSecUtil->createUserEditEvent(
            $this->container->getParameter('fellapp.sitename'), //$sitename
            $emailBody,                                          //$event message
            $user,                                              //user
            $fellapp,                                           //$subjectEntities
            null,                                               //$request
            "FellApp Withdrawal"          //$action
        );

        //dump($toResponsibleEmails);
        //exit('$reasonText='.$reasonText);
        return $emailBody;
    }

    public function sendAcceptedNotificationEmail($fellapp) {
        $userSecUtil = $this->container->get('user_security_utility');
        $emailUtil = $this->container->get('user_mailer_utility');

        $user = $this->security->getUser();

        if( $user instanceof User) {
            //User OK - do nothing
        } else {
            $user = $userSecUtil->findSystemUser();
        }
        if( !$user ) {
            $user = $userSecUtil->findSystemUser();
        }

        $applicant = $fellapp->getUser();
        if( $applicant ) {
            $applicantEmail = $applicant->getSingleEmail();
        } else {
            return false;
        }

        $applicantFullName = $fellapp->getApplicantFullName();
        $fellappType = $fellapp->getFellowshipSubspecialty()."";
        $startDate = $fellapp->getStartDate();
        if( $startDate ) {
            $startDateStr = $fellapp->getStartDate()->format('Y');
        } else {
            $startDateStr = NULL;
        }

        $acceptedEmailSubject = $userSecUtil->getSiteSettingParameter('acceptedEmailSubject',$this->container->getParameter('fellapp.sitename'));
        if( !$acceptedEmailSubject ) {
            //Congratulations on your acceptance to the [Subspecialty] [Year] fellowship at [Institution].
            //Institution should be a variable pre-set to "Weill Cornell Medicine" - if it does not exist, add this field to its Settings.
            $inst = $fellapp->getInstitution()."";
            $acceptedEmailSubject = "Congratulations on your acceptance to the "
                .$fellappType
                ." ".$startDateStr
                ." fellowship at ".$inst
            ;
        } else {
            $acceptedEmailSubject = $this->siteSettingsConstantReplace($acceptedEmailSubject,$fellapp);
        }

        $acceptedEmailBody = $userSecUtil->getSiteSettingParameter('acceptedEmailBody',$this->container->getParameter('fellapp.sitename'));
        if( !$acceptedEmailBody ) {
            //Dear FirstName LastName,
            //We are looking forward to having you join us as a [specialty] fellow in [year]!
            //Weill Cornell Medicine
            $acceptedEmailBody = "Dear $applicantFullName,"
                ."<br><br>"."We are looking forward to having you join us as a $fellappType fellow in $startDateStr!"
                ."<br><br>".$inst
            ;
        } else {
            $acceptedEmailBody = $this->siteSettingsConstantReplace($acceptedEmailBody,$fellapp);
        }

        //get CCs: coordinators and directors
        $directorEmails = $this->getDirectorsOfFellAppEmails($fellapp);
        $coordinatorEmails = $this->getCoordinatorsOfFellAppEmails($fellapp);
        $ccResponsibleEmails = array_unique (array_merge ($coordinatorEmails, $directorEmails));

        $emailUtil->sendEmail( $applicantEmail, $acceptedEmailSubject, $acceptedEmailBody, $ccResponsibleEmails );

        $msg = "Acceptance notification email has been sent to " . $applicantFullName . " (".$applicantEmail.")" . "; CC: ".implode(", ",$ccResponsibleEmails);
        $eventMsg = $msg . "<br><br> Subject:<br>". $acceptedEmailSubject . "<br><br>Body:<br>" . $acceptedEmailBody;

        $userSecUtil->createUserEditEvent(
            $this->container->getParameter('fellapp.sitename'), //$sitename
            $eventMsg,                                          //$event message
            $user,                                              //user
            $fellapp,                                           //$subjectEntities
            null,                                               //$request
            "FellApp Accepted Notification Email Sent"          //$action
        );

        return true;
    }

    public function sendRejectedNotificationEmail($fellapp) {
        $userSecUtil = $this->container->get('user_security_utility');
        $emailUtil = $this->container->get('user_mailer_utility');

        $user = $this->security->getUser();

        if( $user instanceof User) {
            //User OK - do nothing
        } else {
            $user = $userSecUtil->findSystemUser();
        }
        if( !$user ) {
            $user = $userSecUtil->findSystemUser();
        }

        $applicant = $fellapp->getUser();
        if( $applicant ) {
            $applicantEmail = $applicant->getSingleEmail();
        } else {
            return false;
        }

        $applicantFullName = $fellapp->getApplicantFullName();
        $fellappType = $fellapp->getFellowshipSubspecialty()."";
        $startDate = $fellapp->getStartDate();
        if( $startDate ) {
            $startDateStr = $fellapp->getStartDate()->format('Y');
        } else {
            $startDateStr = NULL;
        }

        $rejectedEmailSubject = $userSecUtil->getSiteSettingParameter('rejectedEmailSubject',$this->container->getParameter('fellapp.sitename'));
        if( !$rejectedEmailSubject ) {
            //Thank you for applying to the [Subspecialty] [Year] fellowship at [Institution]
            $inst = $fellapp->getInstitution()."";
            if( !$inst ) {
                $inst = "our institution!";
            }
            $rejectedEmailSubject = "Thank you for applying to the "
                .$fellappType
                ." ".$startDateStr
                ." fellowship at "
                .$inst //fellowship might not have institution anymore. Use subinstitutionname
            ;
        } else {
            $rejectedEmailSubject = $this->siteSettingsConstantReplace($rejectedEmailSubject,$fellapp);
        }

        $rejectedEmailBody = $userSecUtil->getSiteSettingParameter('rejectedEmailBody',$this->container->getParameter('fellapp.sitename'));
        if( !$rejectedEmailBody ) {
            //Dear FirstName LastName,
            //We have reviewed your application to the [specialty] fellowship for [year],
            // and we regret to inform you that we are unable to offer you a position at this time.
            // Please contact us if you have any questions.
            //Weill Cornell Medicine
            $rejectedEmailBody = "Dear $applicantFullName,"
                ."<br><br>"."We have reviewed your application to the $fellappType fellow for $startDateStr"
                ." and we regret to inform you that we are unable to offer you a position at this time."
                ."<br>Please contact us if you have any questions."
                ."<br><br>".$inst
            ;
        } else {
            $rejectedEmailBody = $this->siteSettingsConstantReplace($rejectedEmailBody,$fellapp);
        }

        //get CCs: coordinators and directors
        $directorEmails = $this->getDirectorsOfFellAppEmails($fellapp);
        $coordinatorEmails = $this->getCoordinatorsOfFellAppEmails($fellapp);
        $ccResponsibleEmails = array_unique (array_merge ($coordinatorEmails, $directorEmails));

        $emailUtil->sendEmail( $applicantEmail, $rejectedEmailSubject, $rejectedEmailBody, $ccResponsibleEmails );

        $msg = "Rejection notification email has been sent to " . $applicantFullName . " (".$applicantEmail.")" . "; CC: ".implode(", ",$ccResponsibleEmails);
        $eventMsg = $msg . "<br><br> Subject:<br>". $rejectedEmailSubject . "<br><br>Body:<br>" . $rejectedEmailBody;

        $userSecUtil->createUserEditEvent(
            $this->container->getParameter('fellapp.sitename'), //$sitename
            $eventMsg,                                          //$event message
            $user,                                              //user
            $fellapp,                                           //$subjectEntities
            null,                                               //$request
            "FellApp Rejected Notification Email Sent"          //$action
        );

        return true;
    }

    public function getFellappAcceptanceRejectionEmailSent( $fellapp, $fullNonHtmlInfo=false ) {
        $userServiceUtil = $this->container->get('user_service_utility');

        //process.py script: replaced namespace by ::class: ['AppUserdirectoryBundle:Logger'] by [Logger::class]
        $repository = $this->em->getRepository(Logger::class);
        $dql = $repository->createQueryBuilder("logger");

        //$fellappIdInteger = $fellapp->getId()."";
        //echo "fellappIdInteger=".$fellappIdInteger."<br>";

        $dql->innerJoin('logger.eventType', 'eventType');
        $dql->where("logger.entityName = 'FellowshipApplication' AND logger.entityId = '".$fellapp->getId()."'");

        //$dql->andWhere("logger.event LIKE :eventStr AND logger.event LIKE :eventStr2");
        $dql->andWhere("eventType.name = :eventTypeRejectionStr OR eventType.name = :eventTypeAcceptanceStr");

        $dql->orderBy("logger.id","DESC");
        $query = $dql->getQuery();

        //The status of the work request APCP668-REQ16553 has been changed from 'Pending Histology' to 'Completed and Notified' by Susanna Mirabelli - sum2029 (WCM CWID)

        $rejectionEventType = "FellApp Rejected Notification Email Sent";
        $acceptanceEventType = "FellApp Accepted Notification Email Sent";
        $query->setParameter('eventTypeRejectionStr', $rejectionEventType)->setParameter('eventTypeAcceptanceStr', $acceptanceEventType);

        $loggers = $query->getResult();

        $sentRejectionDatesArr = array();
        $fullRejectionNonHtmlInfoArr = array();
        $sentAcceptanceDatesArr = array();
        $fullAcceptanceNonHtmlInfoArr = array();
        foreach($loggers as $logger) {
            $creationDate = $logger->getCreationdate();
            if( $creationDate ) {
                $creationDate = $userServiceUtil->convertFromUtcToUserTimezone($creationDate);
                if( $logger->getEventType() ) {
                    $eventTypeName = $logger->getEventType()->getName();
                    if( $eventTypeName == $rejectionEventType ) {
                        $sentRejectionDatesArr[] = "<p style='color:red'>".$creationDate->format('m/d/Y'); // . "-rejected"."</p>";
                        if( $fullNonHtmlInfo ) {
                            //on MM/DD/YYYY at HH:MM by FirstNameOfSender LastNameOfSender
                            $fullRejectionNonHtmlInfoArr[] = $creationDate->format('m/d/Y \a\t H:i:s')." by ".$logger->getUsernameOptimal();
                        }
                    } elseif( $eventTypeName == $acceptanceEventType ) {
                        $sentAcceptanceDatesArr[] = "<p style='color:darkgreen'>".$creationDate->format('m/d/Y'); // . "-accepted"."</p>";
                        if( $fullNonHtmlInfo ) {
                            $fullAcceptanceNonHtmlInfoArr[] = $creationDate->format('m/d/Y \a\t H:i:s')." by ".$logger->getUsernameOptimal();
                        }
                    } else {
                        //This case is not possible: if not acceptance or rejection => use rejection array
                        $sentRejectionDatesArr[] = "<p style='color:grey'>".$creationDate->format('m/d/Y H:i:s'); // . "-unknown"."</p>";
                        //if( $fullNonHtmlInfo ) {
                        //    $fullRejectionNonHtmlInfoArr[] = $creationDate->format('m/d/Y')." by ".$logger->getUser()." (Unknown notification email)";
                        //}
                    }
                }
            }
        }

        //$delimiter = "<br>";
        $delimiter = "";

        if( count($sentRejectionDatesArr) > 0 ) {
            $sentRejectionDates = implode($delimiter,$sentRejectionDatesArr);
            //$sentRejectionDates = $this->natural_language_join($sentRejectionDatesArr,'and');
        } else {
            $sentRejectionDates = null;
        }

        if( count($sentAcceptanceDatesArr) > 0 ) {
            $sentAcceptanceDates = implode($delimiter,$sentAcceptanceDatesArr);
            //$sentAcceptanceDates = $this->natural_language_join($sentAcceptanceDatesArr,'and');
        } else {
            $sentAcceptanceDates = null;
        }

//        if( $sentRejectionDates && $sentAcceptanceDates ) {
//            $sentAcceptanceDates = "<br>".$sentAcceptanceDates;
//        }

        $res = array(
            'rejection' => $sentRejectionDates,
            'acceptance' => $sentAcceptanceDates
        );

        if( $fullNonHtmlInfo ) {
            $delimiter = ", ";
            if( count($fullRejectionNonHtmlInfoArr) > 0 ) {
                //$fullRejectionNonHtmlInfo = implode($delimiter,$fullRejectionNonHtmlInfoArr);
                $fullRejectionNonHtmlInfo = $this->natural_language_join($fullRejectionNonHtmlInfoArr,'and');
            } else {
                $fullRejectionNonHtmlInfo = null;
            }

            if( count($fullAcceptanceNonHtmlInfoArr) > 0 ) {
                //$fullAcceptanceNonHtmlInfo = implode($delimiter,$fullAcceptanceNonHtmlInfoArr);
                $fullAcceptanceNonHtmlInfo = $this->natural_language_join($fullAcceptanceNonHtmlInfoArr,'and');
            } else {
                $fullAcceptanceNonHtmlInfo = null;
            }

            $res['fullRejectionNonHtmlInfo'] = $fullRejectionNonHtmlInfo;
            $res['fullAcceptanceNonHtmlInfo'] = $fullAcceptanceNonHtmlInfo;
        }

        return $res;
    }
    public function getRejectionAcceptanceEmailWarning($fellapp,$html=true) {
        //$warningStr = "Warning";
        $warningStr = "";

        $rejectionAcceptanceEmailStr = $this->getFellappAcceptanceRejectionEmailSent($fellapp,true);

        $fullRejectionNonHtmlInfo = $rejectionAcceptanceEmailStr['fullRejectionNonHtmlInfo'];
        $fullAcceptanceNonHtmlInfo = $rejectionAcceptanceEmailStr['fullAcceptanceNonHtmlInfo'];

        $warningArr = array();


        if( $fullRejectionNonHtmlInfo || $fullAcceptanceNonHtmlInfo ) {
            $applicantFullName = $fellapp->getApplicantFullName();
            $fellappType = $fellapp->getFellowshipSubspecialty() . "";
            $startDate = $fellapp->getStartDate();
            if ($startDate) {
                $startDateStr = $fellapp->getStartDate()->format('Y');
            } else {
                $startDateStr = NULL;
            }


            // If one or more rejection notification email has been sent to the same applicant
            // for the same fellowship and the same year, show:
            // “A rejection email has already been sent to this applicant (FirstName LastName)
            // for the FellowshipType FellowshipYear on MM/DD/YYYY at HH:MM by FirstNameOfSender LastNameOfSender.”
            //  (show the timestamps for the latest rejection email if there is more than one)
            if ($fullRejectionNonHtmlInfo && !$fullAcceptanceNonHtmlInfo) {
                $warningArr[] = "A rejection email has already been sent to this applicant $applicantFullName 
                                for the $fellappType $startDateStr on $fullRejectionNonHtmlInfo.";
            }

            // An acceptance email has already been sent to this applicant (FirstName LastName)
            // for the FellowshipType FellowshipYear on MM/DD/YYYY at HH:MM by FirstNameOfSender LastNameOfSender.
            if ($fullAcceptanceNonHtmlInfo && !$fullRejectionNonHtmlInfo) {
                $warningArr[] = "An acceptance email has already been sent to this applicant $applicantFullName 
                                for the $fellappType $startDateStr on $fullAcceptanceNonHtmlInfo.";
            }

            // A rejection email has already been sent to this applicant (FirstName LastName)
            // for the FellowshipType FellowshipYear on MM/DD/YYYY at HH:MM by FirstNameOfSender LastNameOfSender
            // and an acceptance email has already been sent to this applicant (FirstName Lastname)
            // for the FellowshipType FellowshipYear on MM/DD/YYYY at HH:MM by FirstNameOfSender LastNameOfSender.
            if( $fullRejectionNonHtmlInfo && $fullAcceptanceNonHtmlInfo ) {
                $warningArr[] = "A rejection email has already been sent to this applicant $applicantFullName 
                for the $fellappType $startDateStr on $fullRejectionNonHtmlInfo 
                and an acceptance email has already been sent to this applicant $applicantFullName 
                for the $fellappType $startDateStr on $fullAcceptanceNonHtmlInfo.";
            }

            if( count($warningArr) > 0 ) {
                $warningStr = implode("<br>",$warningArr);
            }

            if ($html) {
                $warningStr = "<p style='color:orange'>" . $warningStr . "</p>";
            }
            //exit($warningStr); //testing
        }

        return $warningStr;
    }

    public function siteSettingsConstantReplace( $str, $fellapp, $reference=null, $uploadFormLink=null ) {

        if( !$str || !$fellapp ) {
            return null;
        }

        //[[INSTITUTION]] [[DEPARTMENT]] template variables that would
        // get populated by the full name of the institution and
        // department respectively associated with the specific Fellowship Specialty
        // “Weill Cornell Medicine” “Department of Pathology and Immunology”;
        //  “Washington University School of Medicine in St. Louis” “Department of Pathology and Laboratory Medicine”)

        //[[LOCAL INSTITUTION NAME]] - local institution name (same as 'Local Institution')
        //[[INSTITUTION]] - Institution associated with specific Fellowship Specialty (use 'Local Institution' if empty)
        //[[DEPARTMENT]] - Department associated with specific Fellowship Specialty (use 'Local Institution' if empty)

        $applicantFullName = $fellapp->getApplicantFullName();
        $startDate = $fellapp->getStartDate();
        if( $startDate ) {
            $startDateStr = $fellapp->getStartDate()->format('Y');
        } else {
            $startDateStr = NULL;
        }

        $refereeFullName = '';
        $submitReferenceUrl = '';
        if( $reference ) {
            $refereeFullName = $reference->getDegreeStr().$reference->getFullName();
        }
        if( $uploadFormLink ) {
            $submitReferenceUrl = $uploadFormLink;
        }

        //Temporary Exception for Clinical Chemistry
        //$logger = $this->container->get('logger');
        //$logger->notice("siteSettingsConstantReplace: fellappType=[$fellappType]");
        //echo "fellappType=$fellappType <br>";
//        if( $startDate && $fellappType."" == "Clinical Chemistry" ) {
//            //$startDate = $fellapp->getStartDate();   // DateTime
//            $secondStartDate = (clone $startDate)->modify('+2 years');
//            $secondStartDateStr = $secondStartDate->format('Y');
//            $startDateStr = $startDateStr."-".$secondStartDateStr;
//        }

        //Get institution from fellapp specialty
        $localInstitutionName = NULL;   //[[LOCAL INSTITUTION NAME]]
        $fellappInstName = NULL;        //[[INSTITUTION]] (Weill Cornell Medicine)
        $fellappDepartmentName = NULL;  //[[DEPARTMENT]] (Department of Pathology and Immunology)

        //[[LOCAL INSTITUTION NAME]]
        $userSecUtil = $this->container->get('user_security_utility');
        $localInstitutionName = $userSecUtil->getSiteSettingParameter('localInstitution', $this->container->getParameter('fellapp.sitename'));
        if (!$localInstitutionName) {
            $localInstitutionName = "Institution";
        }

        //[[INSTITUTION]] - Institution associated with specific Fellowship Specialty (use 'Local Institution' if empty)
        $fellappInst = $fellapp->getInstitution();
        if( $fellappInst ) {
            $fellappInstName = $this->getNameFromInstitution($fellappInst); //getRootAbbreviation
        }
        if( !$fellappInstName ) {
            $fellappInstName = $localInstitutionName;
        }

        //[[DEPARTMENT]] - Department associated with specific Fellowship Specialty (use 'Local Institution' if empty)
        if( $fellappInst ) {
            $fellappDepartmentName = $this->getDepartmentNameFromInstitution($fellappInst); //department name ('Pathology and Immunology')
        }
        if( !$fellappDepartmentName ) {
            $fellappDepartmentName = "";
        }

//        if( $localInstitutionName ) {
//            $fullInstName = $localInstitutionName." ".$fellappInst;
//        } else {
//            $localInstitutionName = "Institution";
//        }

        //$fullDepartmentName

        $interviewDateStr = "ENTER-THE-PROPOSED-INTERVIEW-DATE-HERE-MANUALLY-INSTEAD-OF-THIS-TEXT";
        $interviewDate = $fellapp->getInterviewDate();
        if( $interviewDate ) {
            $interviewDateStr = $interviewDate->format('m/d/Y'); //MM/DD/YYYY
        }

        //HUB -> global
        if( $this->isHubServer() ) {
            $fellappSpecialty = $fellapp->getGlobalFellowshipSpecialty();
        } else {
            $fellappSpecialty = $fellapp->getFellowshipSubspecialty();
        }
        $fellappTypeStr = NULL;
        if( $fellappSpecialty ) {
            $fellappTypeStr = $fellappSpecialty.""; //the same as $fellappSpecialty->getNameInstitution()
        }


        $directorsStr = $this->getProgramDirectorStr($fellapp->getFellowshipSubspecialty(),$str);

        $str = str_replace("[[LOCAL INSTITUTION NAME]]",$localInstitutionName,$str);
        $str = str_replace("[[APPLICANT NAME]]",$applicantFullName ?? '',$str);
        $str = str_replace("[[REFEREE NAME]]",$refereeFullName,$str);
        $str = str_replace("[[SUBMIT REFERENCE URL]]",$submitReferenceUrl,$str);
        $str = str_replace("[[START YEAR]]",$startDateStr ?? '',$str);
        $str = str_replace("[[FELLOWSHIP TYPE]]",$fellappTypeStr ?? '',$str);
        $str = str_replace("[[INSTITUTION]]",$fellappInstName,$str);
        $str = str_replace("[[DEPARTMENT]]",$fellappDepartmentName,$str);
        $str = str_replace("[[DIRECTOR]]",$directorsStr,$str);
        $str = str_replace("[[INTERVIEW DATE]]",$interviewDateStr,$str);

        return $str;
    }
    public function getProgramDirectorStr( $fellowshipSubspecialty, $str=NULL ) {
        $directorsStr = "Program Director";

        if( $str && strpos((string)$str, "[[DIRECTOR]]") === false ) {
            return $directorsStr;
        }

        //$fellowshipSubspecialty = $fellapp->getFellowshipSubspecialty();
        if( $fellowshipSubspecialty ) {
            $directors = $fellowshipSubspecialty->getDirectors();
            $usernameArr = array();
            foreach( $directors as $director ) {
                //check if account is not inactivated/banned (ROLE_FELLAPP_BANNED, ROLE_FELLAPP_UNAPPROVED, ROLE_USERDIRECTORY_BANNED, ROLE_USERDIRECTORY_UNAPPROVED)
                if (
                    !$director->isEnabled() ||
                    $this->security->isGranted('ROLE_FELLAPP_BANNED') ||
                    $this->security->isGranted('ROLE_FELLAPP_UNAPPROVED')
                ) {
                    //user is locked, banned or unapproved
                } else {
                    //user is ok
                    $usernameArr[] = $director->getUsernameOptimal();
                }
            }

            if( count($usernameArr) > 0 ) {

                //for two FirstName1 LastName1, Degree(s) and FirstName2 LastName2, Degree(s)
                //for three or more/: FirstName1 LastName1, Degree(s), FirstName2 LastName2, Degree(s), and FirstName3 LastName3, Degree(s)
//                if( count($usernameArr) == 1 ) {
//                    $directorsStr = $usernameArr[0];
//                } elseif( count($usernameArr) == 2 ) {
//                    $directorsStr = $usernameArr[0] . " and " . $usernameArr[1];
//                } elseif( count($usernameArr) == 3 ) {
//                    $directorsStr = $usernameArr[0] . ", " . $usernameArr[1] . " and " . $usernameArr[2];
//                } else {
//                    //do nothing
//                }

                $directorsStr = $this->natural_language_join($usernameArr,'and');

            }
        }

        return $directorsStr;
    }
    /**
     * Join a string with a natural language conjunction at the end.
     * https://gist.github.com/angry-dan/e01b8712d6538510dd9c
     */
    public function natural_language_join(array $list, $conjunction = 'and') {
        $last = array_pop($list);
        if ($list) {
            return implode(', ', $list) . ' ' . $conjunction . ' ' . $last;
        }
        return $last;
    }
    public function getFellappBySubspecialty($fellowshipTypeId) {
        //process.py script: replaced namespace by ::class: ['AppUserdirectoryBundle:FellowshipSubspecialty'] by [FellowshipSubspecialty::class]
        return $this->em->getRepository(FellowshipSubspecialty::class)->find($fellowshipTypeId);
    }

    public function getNotAcceptProgramMessageStr( $specialty ) {
        $userSecUtil = $this->container->get('user_security_utility');
        $notAcceptProgramMessage = $userSecUtil->getSiteSettingParameter(
            'notAcceptProgramMessage',
            $this->container->getParameter('fellapp.sitename')
        );
        if( !$notAcceptProgramMessage ) {
            $notAcceptProgramMessage = "Applications for the ".
                //"[[INSTITUTION DEPARTMENT FELLOWSHIP TYPE]]"." ".
                "[[FELLOWSHIP TYPE]]"." ".
                "fellowship program are not currently being accepted via this system. ".
                "Please contact the program coordinator with any questions.";
        }
        if( $specialty ) {
            //$programStr = $programSpecialtyEntity->getName();
            $programStr = $specialty."";
            $notAcceptProgramMessage = str_replace(
                //"[[INSTITUTION DEPARTMENT FELLOWSHIP TYPE]]",
                "[[FELLOWSHIP TYPE]]",
                $programStr,
                $notAcceptProgramMessage
            );
        } else {
            $notAcceptProgramMessage = "The specified fellowship specialty ".
                "is not currently available via this system. ".
                "Please contact the program coordinator with any questions.";
        }

        return $notAcceptProgramMessage;
    }

    public function getInterviewInvitationSubject( $fellappId ) {
        if( !$fellappId ) {
            //echo "###getInterviewInvitationSubject return null###<br>";
            return null;
        }
        $userSecUtil = $this->container->get('user_security_utility');
        $subject = $userSecUtil->getSiteSettingParameter('subjectInvitedInterview',$this->container->getParameter('fellapp.sitename'));
        //echo "subject=$subject <br>";

        $fellapp = $this->em->getRepository(FellowshipApplication::class)->find($fellappId);
        //echo "fellapp=$fellapp <br>";

        $subject = $this->siteSettingsConstantReplace($subject,$fellapp); //$str,$fellapp
        //echo "subject=$subject <br>";
        //$subject='test';
        return $subject;
    }
    public function getInterviewInvitationBody( $fellappId ) {
        $userSecUtil = $this->container->get('user_security_utility');
        $body = $userSecUtil->getSiteSettingParameter('bodyInvitedInterview',$this->container->getParameter('fellapp.sitename'));

        $fellapp = $this->em->getRepository(FellowshipApplication::class)->find($fellappId);

        $body = $this->siteSettingsConstantReplace($body,$fellapp); //$str,$fellapp

        return $body;
    }

    public function getEmbedPdf( $pdfDocument, $fellapp=null ) {
        if( !$pdfDocument ) {
            return NULL;
        }
        
        //$pdfDocumentPath = $pdfDocument->getAbsoluteUploadFullPath();
        //$logger = $this->container->get('logger');
        $userServiceUtil = $this->container->get('user_service_utility');
        $userUtil = $this->container->get('user_utility');

        $pdfDocumentPath = $userServiceUtil->getDocumentAbsoluteUrl($pdfDocument);
        //$pdfDocumentPath = $userUtil->getRealSchemeUrl($pdfDocumentPath);

        if( !$pdfDocumentPath ) {
            return NULL;
        }

        $embedPdfHtml = '<object type="application/pdf" width="400px" height="400px" data="'.$pdfDocumentPath.'"></object>';
        
        //Convert Complete Application in PDF to link
        if( $fellapp ) {
            $pdfLink = $this->container->get('router')->generate('fellapp_download_pdf', array("id" => $fellapp->getId()), UrlGeneratorInterface::ABSOLUTE_URL);
            $pdfLink = $userUtil->getRealSchemeUrl($pdfLink);
            $pdfLink = $this->convertToHref($pdfLink,'Complete Application in PDF');
            $embedPdfHtml = '<br><br>This '.$pdfLink.' will be attached to the invitation email:<br><br>' . $embedPdfHtml;
        } else {
            $embedPdfHtml = '<br><br>This Complete Application in PDF will be attached to the invitation email:<br><br>' . $embedPdfHtml;
        }

        //$logger->notice("pdfDocumentPath={$pdfDocumentPath}");

        return $embedPdfHtml;
    }
    public function getEmbedPdfByInterview( $interview ) {
        if( !$interview ) {
            return NULL;
        }

        $fellapp = $interview->getFellApp();
        if( !$fellapp ) {
            return NULL;
        }

        return $this->getEmbedPdf($fellapp->getRecentReport());
    }

    public function isFellAppInterviewed( $fellapp ) {
        //definition of the not interviewed applications
        //interviewed means she sets the interview date and then sends interview evaluation emails.
        //The simplest answer if "not interviewed" would be any applicant that if all those are true:
        // (a) was never set to the “Interviewee” status AND
        // (b) does not have any interview feedback AND
        // (c) does not have an interview date field value AND
        // (d) never had any interviewer evaluation emails sent to interviewers

        if( !$fellapp ) {
            return false;
        }
        
        // (a) was never set to the “Interviewee” status AND
        // (b) does not have any interview feedback AND
        // (c) does not have an interview date field value AND
        if( $fellapp->isInterviewed() ) {
            return true;
        }

        //TODO: (d) never had any interviewer evaluation emails sent to interviewers
        if( $this->isInterviewInvitationEmailSent($fellapp) ) {
            return true;
        }

        return false;
    }

    public function isInterviewInvitationEmailSent($fellapp) {
        //get the date from event log
        //process.py script: replaced namespace by ::class: ['AppUserdirectoryBundle:Logger'] by [Logger::class]
        $repository = $this->em->getRepository(Logger::class);
        $dql = $repository->createQueryBuilder("logger");

        $dql->innerJoin('logger.eventType', 'eventType');
        $dql->where("logger.entityName = 'FellowshipApplication' AND logger.entityId = '".$fellapp->getId()."'");

        //$dql->andWhere("logger.event LIKE :eventStr AND logger.event LIKE :eventStr2");
        $dql->andWhere("(eventType.name = :eventType OR logger.event LIKE :eventStr)");

        //$dql->andWhere("logger.event LIKE :eventStr");

        $dql->orderBy("logger.id","DESC");
        $query = $dql->getQuery();

        //$search = "Please review the FELLOWSHIP INTERVIEW SCHEDULE for the candidate";
        $search = "Invited interviewers to rate fellowship application ID";
        $eventType = "Fellowship Application Rating Invitation Emails Resent";
        $query->setParameter('eventType', $eventType)->setParameter('eventStr', '%' . $search . '%');

        $loggers = $query->getResult();

        if( count($loggers) > 0 ) {
            return true;
        }

        return false;
    }

    //felBackupTemplateFileId backupUpdateDatetimeFellApp
    public function getUpdateDateGoogleDriveFile( $fileId ) {
        $logger = $this->container->get('logger');
        $googlesheetmanagement = $this->container->get('fellapp_googlesheetmanagement');

        $service = $googlesheetmanagement->getGoogleService();

        //$backupFileIdFellApp = $userSecUtil->getSiteSettingParameter('backupFileIdFellApp');
        $backupFileIdFellApp = $googlesheetmanagement->getGoogleConfigParameter($fileId);
        if( !$backupFileIdFellApp ) {
            $error = "Warning: felBackupTemplateFileId parameter is not set";
            $logger->notice($error);
            return null; //$error;
        }

        if( !$service ) {
            $error = "Warning: Google API service failed!";
            $logger->notice($error);
            return null; //$error;
        }

        $params = array(
            'fields' => array('modifiedTime')
        );

        //1) get backup file on GoogleDrive
        $backupFile = $service->files->get($backupFileIdFellApp,$params);
        //dump($backupFile);
        //exit('111');

        //$modifiedDate = $backupFile->getModifiedDate(); //datetime V1
        $modifiedDate = $backupFile->getModifiedTime(); //V3

        return $modifiedDate;
    }

    //recBackupTemplateFileId

    //Send a confirmation email to the applicant (plus cc to fellapp admin or platform admin) after submitting public fellapp application via /apply page
    public function applyConfirmationEmail( $fellowshipApplication, $applicant, $statusName ) {
        $userSecUtil = $this->container->get('user_security_utility');
        $userTenantUtil = $this->container->get('user_tenant_utility');
        $emailUtil = $this->container->get('user_mailer_utility');

        //1) Check if a user is already registered
        $email = $applicant->getEmail();

        if( !$email ) {
            return null;
        }

        if( !$fellowshipApplication ) {
            return null;
        }

        if( !$fellowshipApplication->getId() ) {
            return null;
        }

//        $user = $this->checkUserExistByEmail($email,true);
//        $sendSignUpEmail = false;
//        //2) Check if it's a new user (password is not set)
//        if( $user === true ) {
//            //check if password is set
//            $pass = $user->getPassword();
//            if( !$pass ) {
//                //send sign up email
//                $sendSignUpEmail = true;
//            } else {
//                //just a confirmation email
//            }
//        } else {
//            //Logical error
//        }

        $sendSignUpEmail = false;
        //check if applicant has type local-user and password is empty
        $userkeytype = $applicant->getKeytype(); //UsernameType
        if( $userkeytype && $userkeytype->getAbbreviation() == "local-user" ) {
            $pass = $applicant->getPassword();
            if (!$pass) {
                //send sign up email
                $sendSignUpEmail = true;
            } else {
                //just a confirmation email
            }
        }

        //Send a confirmation email is email is set

        //$emailUtil->sendEmail( $responsibleEmails, $populatedSubjectFellApp, $populatedBodyFellApp );
        $adminEmails = $userSecUtil->getUserEmailsByRole($this->container->getParameter('fellapp.sitename'), "Platform Administrator");
        $ccs = $userSecUtil->getUserEmailsByRole($this->container->getParameter('fellapp.sitename'), "Administrator");
        if (!$ccs) {
            $ccs = $adminEmails;
        }

        if( $statusName == 'draft' ) {
            $subject = "New Fellowship Application draft has been created on the public site by " . $applicant . ".";
        }
        if( $statusName == 'active' ) {
            $subject = "New Fellowship Applications has been submitted on the public site by " . $applicant . ".";
        }

        $applicationLink = $userTenantUtil->routerGenerateExternalChanelWrapper(
            'fellapp_show',
            array('id' => $fellowshipApplication->getId())
        );

        $body = $subject . "<br> Fellowship application ID " . $fellowshipApplication->getId() .
            ". Please visit this link to view your fellowship application:"."<br>".
            $applicationLink
        ;
        $body = $body."<br>" . "Your email address serves as your username.";

        if( $sendSignUpEmail ) {
            $resetPasswordUrl = $userTenantUtil->routerGenerateExternalChanelWrapper(
                'fellapp_account_activation'
            );
            $resetPasswordLink = '<a href="'.$resetPasswordUrl.'">'.$resetPasswordUrl.'</a>';
            $body = $body."<br><br>".
                "To complete account activation and continue editing".
                " the fellowship application form draft, please visit the following link: ".
                $resetPasswordLink;
        }

        $body = $body . "<br><br>" .
            "If you have not submitted any draft fellowship applications".
            " or are not clear about the meaning of this message, please ignore this email.";

        $emailUtil->sendEmail($email, $subject, $body, $ccs);

        $userUtil = $this->container->get('user_utility');
        $session = $userUtil->getSession(); //$this->container->get('session');

        //3) Send email with a hash to confirm email
        // https://view.online/fellowship-applications/activate-account-to-edit-draft/12345
        // If click on this email, find signUp with this hash. Do the same as in employees_activate_account
        if( $sendSignUpEmail ) {

            $session->getFlashBag()->add(
                'notice',
                "Confirmation and activation instruction email has been sent to $email"
            );
        } else {
            $session->getFlashBag()->add(
                'notice',
                "Confirmation email has been sent to $email"
            );
        }

    }

    //TODO:
    //send notification email with all application data and attached uploaded documents to
    //ALL the specified coordinators for each Global Fellowship Specialty
    public function sendConfirmationEmailOnSubmition( $fellowshipApplication, $applicant, $statusName ) {
        //send this email only on hub server
        if( $this->isHubServer() === false ) {
            return array(
                'success'=>false,
                'note'=>'Not a hub server'
            );
        }

        //exit('$statusName='.$statusName);
        //send email only if status is 'active'
        if( $statusName != "active" ) {
            return array(
                'success'=>false,
                'note'=>'Status is not active: statusName='.$statusName
            );
        }

        $emailUtil = $this->container->get('user_mailer_utility');

        //1) get all coordinators for $fellowshipApplication's global fellowship specialty
        $directorEmails = $this->getDirectorsOfFellAppEmails($fellowshipApplication);
        $coordinatorEmails = $this->getCoordinatorsOfFellAppEmails($fellowshipApplication);
        $responsibleEmails = array_unique (array_merge ($coordinatorEmails, $directorEmails));

        //2) get applicant email
        if( $applicant ) {
            $applicantEmail = $applicant->getSingleEmail();
            $applicantPhone = $applicant->getSinglePhone();
            $applicantName = $applicant->getUsernameOptimal();
        } else {
            $applicantEmail = null;
            $applicantPhone = null;
            $applicantName = null;
        }

        //3) get all attached files
        $avatars = $fellowshipApplication->getAvatars();
        $cvs = $fellowshipApplication->getCvs();
        $coverLetters = $fellowshipApplication->getCoverLetters();
        $usmlDocs = $fellowshipApplication->getExaminationScores(); //get USML scores files
        $reprimandDocs = $fellowshipApplication->getReprimandDocuments();
        $lawsuitDocs = $fellowshipApplication->getLawsuitDocuments();

        $attachmentData = array();
        foreach($avatars as $attachment) {
            $path = $attachment->getAttachmentEmailPath();
            $attachmentFilename = $attachment->getDescriptiveFilename();
            if( $path ) {
                $attachmentData[] = array('path' => $path, 'name' => $attachmentFilename);
            }
        }
        foreach($cvs as $attachment) {
            $path = $attachment->getAttachmentEmailPath();
            $attachmentFilename = $attachment->getDescriptiveFilename();
            if( $path ) {
                $attachmentData[] = array('path' => $path, 'name' => $attachmentFilename);
            }
        }
        foreach($coverLetters as $attachment) {
            $path = $attachment->getAttachmentEmailPath();
            $attachmentFilename = $attachment->getDescriptiveFilename();
            if( $path ) {
                $attachmentData[] = array('path' => $path, 'name' => $attachmentFilename);
            }
        }
        foreach($usmlDocs as $attachment) {
            $path = $attachment->getAttachmentEmailPath();
            $attachmentFilename = $attachment->getDescriptiveFilename();
            if( $path ) {
                $attachmentData[] = array('path' => $path, 'name' => $attachmentFilename);
            }
        }
        foreach($reprimandDocs as $attachment) {
            $path = $attachment->getAttachmentEmailPath();
            $attachmentFilename = $attachment->getDescriptiveFilename();
            if( $path ) {
                $attachmentData[] = array('path' => $path, 'name' => $attachmentFilename);
            }
        }
        foreach($lawsuitDocs as $attachment) {
            $path = $attachment->getAttachmentEmailPath();
            $attachmentFilename = $attachment->getDescriptiveFilename();
            if( $path ) {
                $attachmentData[] = array('path' => $path, 'name' => $attachmentFilename);
            }
        }

        //4) get all fields in application.
        // Use generateXlsxData(array($fellowshipApplication))
        $fellappImportPopulateHubUtil = $this->container->get('fellapp_importpopulate_hub_util');
        $spreadsheet = $fellappImportPopulateHubUtil->generateXlsxData(array($fellowshipApplication),$returnSpreadsheet=true);

        $writer = new \PhpOffice\PhpSpreadsheet\Writer\Csv($spreadsheet);
        ob_start();
        $writer->save('php://output');
        $csvData = ob_get_clean();
        //then: $email->text("Here is the data:\n\n" . $csvData);

        $date = new \DateTime(); // now
        $formattedDate = $date->format('m-d-Y \a\t H:i');

        $uniqueId = $fellappImportPopulateHubUtil->getFormId($fellowshipApplication);
        $emailSubject = "Fellowship application has been submitted on the Hub server with unique ID " . $uniqueId;
        $emailBody =
            //$emailSubject . " at $institution on $formattedDate.
            $emailSubject . " on $formattedDate."."<br>". //$fellapp->getAllFellowshipSpecialty() has $institution string
            "Applicant's contact information:<br>".
            "Name: $applicantName"."<br>".
            "E-Mail: $applicantEmail"."<br>".
            "Phone: $applicantPhone"."<br>"
        ;

        //$email->attach($csvData, 'report.csv', 'text/csv');
        $emailUtil->sendEmail(
            $responsibleEmails,
            $emailSubject,
            $emailBody,
            $applicantEmail,
            $fromEmail=null,
            $attachmentData,
            $attachmentFilename=null,
            $replyToEmail=null,
            $attachmentInMemoryArray = array(
                'binary'=>$csvData,
                'filename'=>'report.csv',
                'mimetype'=>'text/csv'
            )
        );

        //dump($csvData);
        //exit('sendConfirmationEmailOnSubmition');
        //return true;

        if( count($responsibleEmails) > 0 ) {
            $emailsSent = implode(', ', $responsibleEmails);
            //return $emailsSent;
            return array(
                'success'=>true,
                'note'=>$emailsSent
            );
        }

        return array(
            'success'=>false,
            'note'=>'No emails'
        );
    }

    //TODO: replace strings by true, false, null (possible to simplify and return only user or null for all other cases)
//    public function checkUserExistByPostRequest( $request, $getUser=false ) {
//        $email = $request->request->get('email');
//        if( !$email ) {
//            //echo "checkUserExistByPostRequest: Email not found <br>";
//            $res = null;
//            return $res;
//        }
//        $res = $this->checkUserExistByEmail($email,$getUser);
//        return $res;
//    }
    public function checkUserExistByEmail( $email, $getUser=false ) {

        $em = $this->em;

        //$userExists = false;
        $res = false;
        $user = null;

        //$email = $request->request->get('email');
        if( !$email ) {
            //echo "checkUserExistByEmail: Email not found <br>";
            $res = null;
            return $res;
        }

        $emailCanonical = $this->canonicalize($email);
        //echo "checkUserExistByEmail: emailCanonical=$emailCanonical <br>";

        //New fellowship applicant is generated with email as username => check if username is equal to email address
        if( !$user ) {
            $users = $em->getRepository(User::class)->findByPrimaryPublicUserId($emailCanonical);
            if ( count($users) > 0) {
                $user = $users[0];
            }
        }
        if( !$user ) {
            $users = $em->getRepository(User::class)->findByUsername($emailCanonical."_@_local-user"); //cinava@yahoo.com_@_local-user
            if ( count($users) > 0) {
                $user = $users[0];
            }
        }

        //check if user exists by Email
        if( !$user ) {
            //check by email
            $user = $em->getRepository(User::class)->findOneByEmailCanonical($emailCanonical);
        }

        if( !$user ) {
            $users = $em->getRepository(User::class)->findUserByUserInfoEmail($emailCanonical);
            if ( count($users) > 0) {
                $user = $users[0];
            }
        }

        if( $user && $user->getSingleEmail() ) {
            //echo "checkUserExistByEmail: user found=$user <br>";
            if( $getUser ) {
                return $user;
            }

            //$userExists = true;
            $res = true;
        }
        //echo "checkUserExistByEmail: user not found <br>";

        return $res;
    }
    public function canonicalize($string)
    {
        if (null === $string) {
            return null;
        }

        $encoding = mb_detect_encoding($string);
        $result = $encoding
            ? mb_convert_case($string, MB_CASE_LOWER, $encoding)
            : mb_convert_case($string, MB_CASE_LOWER);

        return $result;
    }

    //NOT USED
    public function getHubConfigParameter( $parameter ) {
        $hubConfig = $this->getOrCreateHubConfig();

        if( $hubConfig === null ) {
            return null;
        }

        if( $parameter == null ) {
            return $hubConfig;
        }

        $getSettingMethod = "get".$parameter;

        $res = NULL;
        if( method_exists($hubConfig, $getSettingMethod) ) {
            $res = $hubConfig->$getSettingMethod();
        } else {
            throw new \Exception("Global site setting parameter does not exist: ".$parameter);
            //return null;
        }

        $em = $this->em;
        $em->detach($hubConfig);

        return $res;
    }
    //NOT USED
    public function getOrCreateHubConfig() {
        //exit('getOrCreateHubConfig');
        $em = $this->em;
        $entities = $em->getRepository(HubConfig::class)->findAll();

        if( count($entities) > 1 ) {
            throw new \Exception( 'Must have only one parameter object. Found '.count($entities).'object(s)' );
        }

        $hubConfig = null;
        if( count($entities) == 1 ) {
            $hubConfig = $entities[0];
        }

        //create one FellAppSiteParameter
        if( !$hubConfig ) {
            //echo "FellAppSiteParameter null <br>";
            $hubConfig = new HubConfig();
            $em->flush($hubConfig);
        }

        return $hubConfig;
    }

    //Get the link to the fellowship application form based on "Retrieval method for fellowship applications"
    public function getFellappFormLink( $linkName=null ) {
        $userSecUtil = $this->container->get('user_security_utility');
        $retrievalMethod = $userSecUtil->getSiteSettingParameter('retrievalMethod',$this->container->getParameter('fellapp.sitename'));
        //echo "retrievalMethod=[$retrievalMethod] <br>";
        $fellappFormLink = "";
        switch (trim($retrievalMethod)) {
            case "None (Manually uploaded)":
                break;
            case "Google Drive":
                $fellappFormUrl = $userSecUtil->getSiteSettingParameter(
                    'applicationPageLinkFellApp',
                    $this->container->getParameter('fellapp.sitename')
                );
                if( !$linkName ) {
                    $linkName = $fellappFormUrl;
                }
                $fellappFormLink = '<a href="'.$fellappFormUrl.'">'.$linkName.'</a>';
                break;
            case "Dedicated public tandem hub server tenant instance":
                //echo "Case: Dedicated public tandem hub server tenant instance <br>";
                //$fellappFormHubUrl = $this->getHubConfigParameter('hubFellappFormUrl');
                $fellappFormHubUrl = $userSecUtil->getSiteSettingParameter(
                    'hubFellappFormUrl',
                    $this->container->getParameter('fellapp.sitename')
                );
                if( !$linkName ) {
                    $linkName = $fellappFormHubUrl;
                }
                //echo "fellappFormHubUrl=$fellappFormHubUrl <br>";
                $fellappFormLink = '<a href="'.$fellappFormHubUrl.'">'.$linkName." on the Hub server".'</a>';
                break;
            case "Both Google Drive and a dedicated public tandem hub server tenant instance":
                $fellappFormGoogleUrl = $userSecUtil->getSiteSettingParameter(
                    'applicationPageLinkFellApp',
                    $this->container->getParameter('fellapp.sitename')
                );
                //echo "fellappFormGoogleUrl=$fellappFormGoogleUrl <br>";
                //$fellappFormHubUrl = $userSecUtil->getSiteSettingParameter('hubFellappFormUrl',$this->container->getParameter('fellapp.sitename'));
                //$fellappFormHubUrl = $this->getHubConfigParameter('hubFellappFormUrl');
                $fellappFormHubUrl = $userSecUtil->getSiteSettingParameter(
                    'hubFellappFormUrl',
                    $this->container->getParameter('fellapp.sitename')
                );
                //echo "fellappFormHubUrl=$fellappFormHubUrl <br>";
                if( $fellappFormGoogleUrl ) {
                    if( !$linkName ) {
                        $linkName = $fellappFormGoogleUrl;
                    }
                    $fellappFormLink = $fellappFormLink . '<a href="' . $fellappFormGoogleUrl . '">' . $linkName." on the Google server" . '</a>';
                }
                if( $fellappFormHubUrl ) {
                    if( $fellappFormLink ) {
                        $fellappFormLink = $fellappFormLink . "<br>";
                    }
                    if( !$linkName ) {
                        $linkName = $fellappFormHubUrl;
                    }
                    $fellappFormLink = $fellappFormLink . '<a href="' . $fellappFormHubUrl . '">' . $linkName." on the Hub server" . '</a>';
                }
                break;
            default:
                $fellappFormUrl = $userSecUtil->getSiteSettingParameter('applicationPageLinkFellApp',$this->container->getParameter('fellapp.sitename'));
                $fellappFormLink = '<a href="'.$fellappFormUrl.'">'.$fellappFormUrl.'</a>';
        }
        //echo "fellappFormLink=[$fellappFormLink] <br>";

        return $fellappFormLink;
    }

    public function getFellappRecommendationFormLink( $fellapp ) {
        $userSecUtil = $this->container->get('user_security_utility');

        //Using Google: $googleFormId = dpino_dhs_lacounty_gov_Pino_Devon_2024-12-16_04_56_45
        //But, $googleFormId can be used by hub server too to store the received fellowship application ID on the hub server
//        $googleFormId = $fellapp->getGoogleFormId();
//        if( $googleFormId && $googleFormId != null ) {
//            $fellappRecLetterUrl = $userSecUtil->getSiteSettingParameter(
//                'fellappRecLetterUrl',
//                $this->container->getParameter('fellapp.sitename')
//            );
//            return $fellappRecLetterUrl;
//        }

        //$retrievalMethod = $userSecUtil->getSiteSettingParameter('retrievalMethod',$this->container->getParameter('fellapp.sitename'));
//        $retrievalMethod = "";
//        $retrievalMethodEntity = $fellapp->getRetrievalMethod();
//        if( $retrievalMethodEntity ) {
//            $retrievalMethod = $retrievalMethodEntity->getName();
//        }
//
//        //if fellapp does not have retrieval method then get it from fellowhsip site settings
//        if( !$retrievalMethod ) {
//            $fellappSiteParam = $userSecUtil->getSpecificSiteSettingParameter($this->container->getParameter('fellapp.sitename'));
//            $retrievalMethod = $fellappSiteParam->getRetrievalMethod()."";
//        }
        $retrievalMethod = $this->getFellappRetrievalMethod($fellapp);
        if( $retrievalMethod ) {
            $retrievalMethod = trim($retrievalMethod);
        }

        //echo "retrievalMethod=[$retrievalMethod] <br>";
        $fellappRecLetterUrl = null;
        switch ( $retrievalMethod ) {
            case "None (Manually uploaded)":
                break;
            case "Google Drive":
                $fellappRecLetterUrl = $userSecUtil->getSiteSettingParameter(
                    'fellappRecLetterUrl',
                    $this->container->getParameter('fellapp.sitename')
                );
                break;
            case "Dedicated public tandem hub server tenant instance":
                $fellappRecLetterUrl = $userSecUtil->getSiteSettingParameter(
                    'hubRecletterFormUrl',
                    $this->container->getParameter('fellapp.sitename')
                );
                break;
            case "Both Google Drive and a dedicated public tandem hub server tenant instance":
                $fellappRecLetterUrl = $userSecUtil->getSiteSettingParameter(
                    'hubRecletterFormUrl',
                    $this->container->getParameter('fellapp.sitename')
                );
                break;
            default:
                //default to: hubRecletterFormUrl
//                $fellappRecLetterUrl = $userSecUtil->getSiteSettingParameter(
//                    'hubRecletterFormUrl',
//                    $this->container->getParameter('fellapp.sitename')
//                );
                //As legacy for previous fellowship application when retrievalMethod was not set, use the Google Drive URL
                $fellappRecLetterUrl = $userSecUtil->getSiteSettingParameter(
                    'fellappRecLetterUrl',
                    $this->container->getParameter('fellapp.sitename')
                );
        }
        //echo "fellappFormLink=[$fellappFormLink] <br>";

        return $fellappRecLetterUrl;
    }

    public function getFellappRetrievalMethod( $fellapp=null ) {
        $userSecUtil = $this->container->get('user_security_utility');
        $retrievalMethod = null;

        if( $fellapp ) {
            $retrievalMethodEntity = $fellapp->getRetrievalMethod();
            if ($retrievalMethodEntity) {
                $retrievalMethod = $retrievalMethodEntity->getName();
            }
        }

        //if fellapp does not have retrieval method then get it from fellowhsip site settings
        if( !$retrievalMethod ) {
            $fellappSiteParam = $userSecUtil->getSpecificSiteSettingParameter($this->container->getParameter('fellapp.sitename'));
            if( $fellappSiteParam ) {
                $retrievalMethod = $fellappSiteParam->getRetrievalMethod() . "";
            }
        }
        return $retrievalMethod;
    }
} 