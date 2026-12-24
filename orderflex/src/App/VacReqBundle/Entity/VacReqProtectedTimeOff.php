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
use Doctrine\Common\Collections\ArrayCollection;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

//Protected Time Off (faculty sick leave) request: notify-only, auto-approved.
//A request holds one or more datetime-range periods measured in hours.
#[ORM\Table(name: 'vacreq_protected')]
#[ORM\Entity]
#[ORM\HasLifecycleCallbacks]
class VacReqProtectedTimeOff
{

    #[ORM\Id]
    #[ORM\Column(type: 'integer')]
    #[ORM\GeneratedValue(strategy: 'SEQUENCE')]
    private $id;

    //Person Away
    #[ORM\JoinColumn(name: 'user_id', referencedColumnName: 'id', nullable: true)]
    #[ORM\ManyToOne(targetEntity: 'App\UserdirectoryBundle\Entity\User')]
    private $user;

    //Who submitted the request (can differ from Person Away for proxy submissions)
    #[ORM\JoinColumn(name: 'submitter_id', referencedColumnName: 'id', nullable: true)]
    #[ORM\ManyToOne(targetEntity: 'App\UserdirectoryBundle\Entity\User')]
    private $submitter;

    #[ORM\JoinColumn(name: 'updateAuthor', referencedColumnName: 'id', nullable: true)]
    #[ORM\ManyToOne(targetEntity: 'App\UserdirectoryBundle\Entity\User')]
    private $updateUser;

    #[ORM\Column(type: 'datetime', nullable: true)]
    private $createDate;

    #[ORM\Column(type: 'datetime', nullable: true)]
    private $updateDate;

    #[ORM\Column(type: 'string', nullable: true)]
    private $phone;

    //Organizational Group
    #[ORM\JoinColumn(name: 'institution_id', referencedColumnName: 'id', nullable: true)]
    #[ORM\ManyToOne(targetEntity: 'App\UserdirectoryBundle\Entity\Institution')]
    private $institution;

    //pending, approved, rejected, canceled
    #[ORM\Column(type: 'string', nullable: true)]
    private $status;

    //leaveType: 'paid' (accrued/carryover bucket) or 'unpaid' (32h NYC bucket, no carryover)
    #[ORM\Column(type: 'string', nullable: true)]
    private $leaveType;

    //Optional free text comment (three line text)
    #[ORM\Column(type: 'text', nullable: true)]
    private $comment;

    #[ORM\JoinColumn(name: 'approver_id', referencedColumnName: 'id', nullable: true)]
    #[ORM\ManyToOne(targetEntity: 'App\UserdirectoryBundle\Entity\User')]
    private $approver;

    #[ORM\Column(type: 'datetime', nullable: true)]
    private $approvedRejectDate;

    #[ORM\Column(type: 'text', nullable: true)]
    private $approverComment;

    //extra status i.e. "cancellation-request"
    #[ORM\Column(type: 'string', nullable: true)]
    private $extraStatus;

    #[ORM\OneToMany(targetEntity: 'VacReqProtectedPeriod', mappedBy: 'request', cascade: ['persist', 'remove'], orphanRemoval: true)]
    private $periods;


    public function __construct( $user=null ) {
        $this->periods = new ArrayCollection();

        if( $user ) {
            $this->setSubmitter($user);
            $this->setUser($user);
        }

        //auto-approve: notify only, no review required
        $this->setStatus('approved');
        $this->setCreateDate(new \DateTime());
    }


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
     * @return mixed
     */
    public function getUser()
    {
        return $this->user;
    }

    /**
     * @param mixed $user
     */
    public function setUser($user)
    {
        $this->user = $user;
    }

    /**
     * @return mixed
     */
    public function getSubmitter()
    {
        return $this->submitter;
    }

    /**
     * @param mixed $submitter
     */
    public function setSubmitter($submitter)
    {
        $this->submitter = $submitter;
    }

    /**
     * @return mixed
     */
    public function getUpdateUser()
    {
        return $this->updateUser;
    }

    /**
     * @param mixed $updateUser
     */
    public function setUpdateUser($updateUser)
    {
        $this->updateUser = $updateUser;
    }

    /**
     * @return \DateTime
     */
    public function getCreateDate()
    {
        return $this->createDate;
    }

    /**
     * @param \DateTime $createDate
     */
    public function setCreateDate($createDate)
    {
        $this->createDate = $createDate;
    }

    /**
     * @return mixed
     */
    public function getUpdateDate()
    {
        return $this->updateDate;
    }

    #[ORM\PreUpdate]
    public function setUpdateDate()
    {
        $this->updateDate = new \DateTime();
    }

    /**
     * @return mixed
     */
    public function getPhone()
    {
        return $this->phone;
    }

    /**
     * @param mixed $phone
     */
    public function setPhone($phone)
    {
        $this->phone = $phone;
    }

    /**
     * @return mixed
     */
    public function getInstitution()
    {
        return $this->institution;
    }

    /**
     * @param mixed $institution
     */
    public function setInstitution($institution)
    {
        $this->institution = $institution;
    }

    /**
     * @return mixed
     */
    public function getStatus()
    {
        return $this->status;
    }

    /**
     * @param mixed $status
     */
    public function setStatus($status)
    {
        $this->status = $status;
    }

    /**
     * @return mixed
     */
    public function getLeaveType()
    {
        return $this->leaveType;
    }

    /**
     * @param mixed $leaveType
     */
    public function setLeaveType($leaveType)
    {
        $this->leaveType = $leaveType;
    }

    /**
     * @return mixed
     */
    public function getComment()
    {
        return $this->comment;
    }

    /**
     * @param mixed $comment
     */
    public function setComment($comment)
    {
        $this->comment = $comment;
    }

    /**
     * @return mixed
     */
    public function getApprover()
    {
        return $this->approver;
    }

    /**
     * @param mixed $approver
     */
    public function setApprover($approver)
    {
        $this->approver = $approver;
    }

    /**
     * @return mixed
     */
    public function getApprovedRejectDate()
    {
        return $this->approvedRejectDate;
    }

    /**
     * @param mixed $approvedRejectDate
     */
    public function setApprovedRejectDate($approvedRejectDate)
    {
        $this->approvedRejectDate = $approvedRejectDate;
    }

    /**
     * @return mixed
     */
    public function getApproverComment()
    {
        return $this->approverComment;
    }

    /**
     * @param mixed $approverComment
     */
    public function setApproverComment($approverComment)
    {
        $this->approverComment = $approverComment;
    }

    /**
     * @return mixed
     */
    public function getExtraStatus()
    {
        return $this->extraStatus;
    }

    /**
     * @param mixed $extraStatus
     */
    public function setExtraStatus($extraStatus)
    {
        $this->extraStatus = $extraStatus;
    }

    /**
     * @return ArrayCollection|VacReqProtectedPeriod[]
     */
    public function getPeriods()
    {
        return $this->periods;
    }

    public function addPeriod($period)
    {
        if( $period && !$this->periods->contains($period) ) {
            $this->periods->add($period);
            $period->setRequest($this);
        }
    }

    public function removePeriod($period)
    {
        $this->periods->removeElement($period);
    }

    //Total quantity of hours of all periods
    public function getTotalHours()
    {
        $total = 0;
        foreach( $this->getPeriods() as $period ) {
            $total = $total + $period->getQuantityHours();
        }
        return $total;
    }

    //final request date range: min period start - max period end
    public function getFinalStartEndDates( $requestTypeStr=null ) {
        $res = array();
        $res['startDate'] = null;
        $res['endDate'] = null;
        foreach( $this->getPeriods() as $period ) {
            $startDateTime = $period->getStartDateTime();
            $endDateTime = $period->getEndDateTime();
            if( !$res['startDate'] || ( $startDateTime && $startDateTime < $res['startDate'] ) ) {
                $res['startDate'] = $startDateTime;
            }
            if( !$res['endDate'] || ( $endDateTime && $endDateTime > $res['endDate'] ) ) {
                $res['endDate'] = $endDateTime;
            }
        }
        return $res;
    }

    //Paid sick leave: 6/27/2022 9:00 - 6/28/2022 17:00, 8.00 h (Approved)
    public function printRequestShort() {
        $res = $this->getLeaveTypeName().": ".$this->getTotalHours()." h";
        $status = $this->getStatus();
        if( $status ) {
            $res .= " (".ucfirst($status).")";
        }
        return $res;
    }

    public function getLeaveTypeName() {
        if( $this->getLeaveType() == 'unpaid' ) {
            return "Unpaid Protected Time Off";
        }
        return "Paid Protected Time Off";
    }

    public function printRequest( $container=null )
    {
        $break = "<br>";

        $res = "";

        if( $this->getApproverComment() ) {
            $res .= "Approver Comment: ".$this->getApproverComment().$break.$break;
        }

        $res .= $this->getRequestName()." ID #".$this->getId().$break;
        if( $this->getCreateDate() ) {
            $res .= "Submitted on: ".$this->getCreateDate()->format('m-d-Y').$break;
        }

        $res .= $this->createUseStrUrl($this->getSubmitter(),"Submitter:",$container).$break;
        $res .= $this->createUseStrUrl($this->getUser(),"Person Away:",$container).$break;

        if( $this->getApprover() ) {
            $res .= $this->createUseStrUrl($this->getApprover(), "Approver:", $container) . $break;
        }

        if( $this->getApprovedRejectDate() ) {
            $res .= "Reviewed and response issued on: " . $this->getApprovedRejectDate()->format('m-d-Y') . $break;
        }
        $res .= "Organizational Group: ".$this->getInstitution().$break;

        $res .= "Phone Number for the person away: ".$this->getPhone().$break;

        $status = $this->getStatus();
        $statusStr = ucwords($status);
        if( $status == 'pending' ) {
            $statusStr = $statusStr . " review";
        }

        $res .= $break;
        $res .= "### ".$this->getRequestName()." ###".$break;
        $res .= $break;
        $res .= "Status: ".$statusStr.$break;
        $res .= "Leave Type: ".$this->getLeaveTypeName().$break;

        foreach( $this->getPeriods() as $period ) {
            $res .= $period."".$break;
        }

        $res .= "Total: ".$this->getTotalHours()." hours".$break;

        if( $this->getComment() ) {
            $res .= "Comment: ".$this->getComment().$break;
        }

        return $res;
    }

    public function isOverallStatus( $status ) {
        if( $this->getStatus() == $status ) {
            return true;
        }
        return false;
    }

    //return pending or complete
    public function getOverallStatus() {
        $status = $this->getStatus();
        return $status;
    }
    public function getDetailedStatus() {
        return $this->getRequestName()." ".$this->getStatus();
    }

    //"Submitter: " . $this->getSubmitter() . (url)
    public function createUseStrUrl( $user, $label, $container ) {
        if( !$user ) {
            return "";
        }
        if( !$container ) {
            return $label . " " . $user . "";
        }

        $userUrl = $container->get('router')->generate(
            'vacreq_showuser',
            array(
                'id' => $user->getId()
            ),
            UrlGeneratorInterface::ABSOLUTE_URL
        );

        $userStrUrl = $label . " " . $user . " (" . $userUrl . ")";

        return $userStrUrl;
    }

    public function getEmailSubject() {
        //Protected Time Off Request from Victor Brodsky, MD (#3)
        $subject = $this->getRequestName()." from ".$this->getUser()->getUsernameOptimal()." (#".$this->getId().")";
        return $subject;
    }

    public function getRequestSubject() {
        if( $this->getDetailedStatus() ) {
            $subject = $this->getDetailedStatus() . " [Request ID #" . $this->getId() ."]";
        } else {
            $subject = "Request ID #" . $this->getId();
        }

        return $subject;
    }

    public function getRequestMessageHeader() {

        $header = "ID #".$this->getId();

        $status = $this->getStatus();

        if( $status == 'pending' ) {
            $status = 'set to Pending';
        }

        if( $status ) {
            $header = $this->getRequestName()." has been ".$status;
        }

        return $header;
    }

    public function getRequestName() {
        $requestName = "Protected Time Off Request";
        if( $this->getLeaveType() ) {
            $requestName = ucfirst($this->getLeaveType())." ".$requestName;
        }
        return $requestName;
    }

    public function getRequestType() {
        return null;
    }
    public function getRequestTypeAbbreviation() {
        return "protected";
    }

    public function getArrayFields() {
        $fieldsArr = array(
            'phone','institution',
            'status','approverComment',
            'leaveType','comment'
        );
        return $fieldsArr;
    }

    public function hasBusinessRequest() {
        return false;
    }

    public function hasVacationRequest() {
        return false;
    }

    public function getInformUsers()
    {
        //Add informUsers field or use this method which is called by VacReqUtil->getAllInformUsers
        return array();
    }

    public function __toString()
    {
        $break = "<br>";

        $status = $this->getStatus();
        $statusStr = ucwords($status);
        if( $status == 'pending' ) {
            $statusStr = $statusStr . " review";
        }

        $res = "### ".$this->getRequestName()." ###".$break;
        $res .= $break;
        $res .= "Status: ".$statusStr.$break;
        $res .= "Leave Type: ".$this->getLeaveTypeName().$break;
        $res .= "Total: ".$this->getTotalHours()." hours".$break;

        if( $this->getApproverComment() ) {
            $res .= "Approver Comment: ".$this->getApproverComment().$break;
        }

        return $res;
    }

}
