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

namespace App\VacReqBundle\Controller;

use App\UserdirectoryBundle\Controller\OrderAbstractController;
use App\UserdirectoryBundle\Entity\User;
use App\VacReqBundle\Entity\VacReqProtectedTimeOff;
use App\VacReqBundle\Entity\VacReqProtectedPeriod;
use App\VacReqBundle\Form\VacReqProtectedTimeOffType;
use Symfony\Bridge\Twig\Attribute\Template;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

//vacreq site
//"Request protected time off" page to track faculty sick leave (NYS Labor Law 196-b / NYC ESSTA).
//Requests are auto approved on submit: the approval group is only notified;
//an approver or admin can later cancel or edit the request.
class ProtectedTimeOffController extends OrderAbstractController
{

    #[Route(path: '/enter-protected-time-off', name: 'vacreq_request_protected_time_off', methods: ['GET', 'POST'])]
    #[Template('AppVacReqBundle/ProtectedTimeOff/new.html.twig')]
    public function requestProtectedTimeOffAction(Request $request)
    {
        if(
            false == $this->isGranted('ROLE_VACREQ_OBSERVER') &&
            false == $this->isGranted('ROLE_VACREQ_SUBMITTER') &&
            false == $this->isGranted('ROLE_VACREQ_PROXYSUBMITTER') &&
            false == $this->isGranted('ROLE_VACREQ_APPROVER') &&
            false == $this->isGranted('ROLE_VACREQ_SUPERVISOR')
        ) {
            return $this->redirect( $this->generateUrl('vacreq-nopermission') );
        }

        $userSecUtil = $this->container->get('user_security_utility');
        $vacreqProtectedUtil = $this->container->get('vacreq_protected_util');
        $em = $this->getDoctrine()->getManager();
        $user = $this->getUser();

        $enableProtectedTimeOff = $vacreqProtectedUtil->isEnabled();
        if( !$enableProtectedTimeOff ) {
            //Flash
            $this->addFlash(
                'notice',
                'Protected Time Off Request page is disabled for this year'
            );
            return $this->redirect( $this->generateUrl('vacreq-nopermission') );
        }

        $entity = new VacReqProtectedTimeOff($user);
        //start with one empty period subsection; more are added in JS via the form prototype
        $entity->addPeriod(new VacReqProtectedPeriod());

        $cycle = 'new';

        $form = $this->createProtectedForm($entity,$cycle,$request);

        $form->handleRequest($request);

        if( $form->isSubmitted() && $form->isValid() ) { //new

            $res = $this->validateAndFinalizePeriods($entity);
            if( $res !== true ) {
                $form->addError(new FormError($res));
            } else {

                //auto approved
                $entity->setStatus('approved');
                $entity->setApprovedRejectDate(new \DateTime());

                $em->persist($entity);
                $em->flush();

                $requestName = $entity->getRequestName();
                $emailUtil = $this->container->get('user_mailer_utility');
                $break = "<br>";

                //set confirmation email to submitter and approver and email users
                $css = null;
                $personAway = $entity->getUser();
                $personAwayEmail = $personAway->getSingleEmail();

                if( $personAway->getId() != $user->getId() ) {
                    //cc to submitter
                    $css = $user->getSingleEmail();
                }

                if( !$personAwayEmail ) {
                    $personAwayEmail = $css;
                    $this->addFlash(
                        'notice',
                        "Away person's email is not set. Sent confirmation email to $personAwayEmail instead."
                    );
                }

                $subject = $requestName." Confirmation (#".$entity->getId().")";

                $message = "Dear ".$entity->getUser()->getUsernameOptimal().",".$break.$break;
                $message .= "You have successfully submitted the ".$requestName." #".$entity->getId().".";
                $message .= $break.$break.$entity->printRequest($this->container)."".$break;
                $message .= $break."The ".$requestName." is automatically approved.".
                    " The approval group of your organizational group has been notified.".
                    $break.$break."**** PLEASE DO NOT REPLY TO THIS EMAIL ****";
                $emailUtil->sendEmail( $personAwayEmail, $subject, $message, $css, null );

                //notify approvers and email users (no approval action required)
                $approversNameStr = $this->sendConfirmationEmailToProtectedApprovers( $entity );

                //Event Log
                $eventType = "Protected Time Off Request Created";
                $event = $requestName . " for ".$entity->getUser()." has been submitted and automatically approved.".
                    " Notification email has been sent to ".$approversNameStr;
                $event = $event . $break.$break. $entity->printRequest();

                $userSecUtil->createUserEditEvent($this->getParameter('vacreq.sitename'), $event, $user, $entity, $request, $eventType);

                //Flash
                $this->addFlash(
                    'notice',
                    $event
                );

                return $this->redirectToRoute('vacreq_protected_show',array('id' => $entity->getId()));
            }
        }

        $summary = $vacreqProtectedUtil->getBalanceSummary($entity->getUser());

        return array(
            'entity' => $entity,
            'form' => $form->createView(),
            'title' => 'Enter Protected Time Off (Sick Leave)',
            'cycle' => $cycle,
            'summary' => $summary
        );
    }

    //remove empty period subsections, recalculate hours server side,
    //return true or the error message
    public function validateAndFinalizePeriods( $entity ) {
        $validCount = 0;
        $hasDataCount = 0;

        foreach( $entity->getPeriods() as $period ) {
            //completely empty subsection: drop it silently
            if( !$period->getStartDate() && !$period->getStartTime() && !$period->getEndDate() && !$period->getEndTime() ) {
                $entity->removePeriod($period);
                continue;
            }
            $hasDataCount++;
            if( !$period->isValidPeriod() ) {
                return "Each period must have a valid 'From' and 'To' date/time with 'To' after 'From'.".
                    " Please fix or remove the invalid period.";
            }
            $period->recalculateQuantityHours();
            $validCount++;
        }

        if( $validCount == 0 ) {
            return "Please add at least one valid time away period.";
        }

        return true;
    }

    /**
     * My protected time off requests
     */
    #[Route(path: '/protected-time-off/my-requests', name: 'vacreq_myprotectedrequests', methods: ['GET'])]
    #[Template('AppVacReqBundle/ProtectedTimeOff/index.html.twig')]
    public function myProtectedRequestsAction(Request $request)
    {
        if(
            false == $this->isGranted('ROLE_VACREQ_OBSERVER') &&
            false == $this->isGranted('ROLE_VACREQ_SUBMITTER') &&
            false == $this->isGranted('ROLE_VACREQ_PROXYSUBMITTER') &&
            false == $this->isGranted('ROLE_VACREQ_APPROVER') &&
            false == $this->isGranted('ROLE_VACREQ_SUPERVISOR')
        ) {
            return $this->redirect( $this->generateUrl('vacreq-nopermission') );
        }

        $em = $this->getDoctrine()->getManager();
        $user = $this->getUser();

        $repository = $em->getRepository(VacReqProtectedTimeOff::class);
        $dql = $repository->createQueryBuilder("request");
        $dql->select('request');
        $dql->leftJoin("request.user", "user");
        $dql->leftJoin("user.infos", "infos");
        $dql->leftJoin("request.institution", "institution");
        $dql->leftJoin("request.submitter", "submitter");
        $dql->leftJoin("request.periods", "periods")->addSelect("periods");
        $dql->where("user.id = :userId OR submitter.id = :userId");
        $dql->orderBy('request.id','DESC');
        $query = $dql->getQuery();
        $query->setParameter('userId', $user->getId());

        $limit = 30;
        $paginator  = $this->container->get('knp_paginator');
        $pagination = $paginator->paginate(
            $query,
            $request->query->get('page', 1),
            $limit
        );

        $routeName = $request->attributes->get('_route');

        return array(
            'pagination' => $pagination,
            'routename' => $routeName,
            'title' => 'My Protected Time Off Requests',
        );
    }

    /**
     * Incoming protected time off requests (approver/admin/supervisor view)
     */
    #[Route(path: '/protected-time-off/incoming', name: 'vacreq_protectedrequests', methods: ['GET'])]
    #[Template('AppVacReqBundle/ProtectedTimeOff/index.html.twig')]
    public function incomingRequestsAction(Request $request)
    {
        if(
            false == $this->isGranted('ROLE_VACREQ_APPROVER') &&
            false == $this->isGranted('ROLE_VACREQ_SUPERVISOR') &&
            false == $this->isGranted('ROLE_VACREQ_ADMIN')
        ) {
            return $this->redirect( $this->generateUrl('vacreq-nopermission') );
        }

        $vacreqUtil = $this->container->get('vacreq_util');
        $em = $this->getDoctrine()->getManager();
        $user = $this->getUser();

        $repository = $em->getRepository(VacReqProtectedTimeOff::class);
        $dql = $repository->createQueryBuilder("request");
        $dql->select('request');
        $dql->leftJoin("request.user", "user");
        $dql->leftJoin("user.infos", "infos");
        $dql->leftJoin("request.institution", "institution");
        $dql->leftJoin("request.periods", "periods")->addSelect("periods");

        //limit to the groups the user can approve for (admins see all)
        if( false == $this->isGranted('ROLE_VACREQ_ADMIN') ) {
            $groupParams = array();
            $groupParams['permissions'][] = array('objectStr'=>'VacReqProtectedTimeOff','actionStr'=>'changestatus');
            $groupParams['permissions'][] = array('objectStr'=>'VacReqRequest','actionStr'=>'changestatus');
            $groupParams['permissions'][] = array('objectStr'=>'VacReqRequestFloating','actionStr'=>'changestatus');
            $groupInstitutions = $vacreqUtil->getGroupsByPermission($user,$groupParams);

            if( count($groupInstitutions) == 0 ) {
                return $this->redirect( $this->generateUrl('vacreq-nopermission') );
            }

            $dql->andWhere("institution.id IN (:groupIds)");
            $groupIds = array();
            //getGroupsByPermission returns institution id => institution name string
            //(or institution objects when 'asObject' is set); the ids are the keys
            foreach( $groupInstitutions as $groupId => $groupInstitution ) {
                if( is_object($groupInstitution) ) {
                    $groupIds[] = $groupInstitution->getId();
                } else {
                    $groupIds[] = $groupId;
                }
            }
            $dql->setParameter('groupIds', $groupIds);
        }

        $dql->orderBy('request.id','DESC');
        $query = $dql->getQuery();

        $limit = 30;
        $paginator  = $this->container->get('knp_paginator');
        $pagination = $paginator->paginate(
            $query,
            $request->query->get('page', 1),
            $limit
        );

        $routeName = $request->attributes->get('_route');

        return array(
            'pagination' => $pagination,
            'routename' => $routeName,
            'title' => 'Incoming Protected Time Off Requests',
        );
    }

    #[Route(path: '/protected-time-off/show/{id}', name: 'vacreq_protected_show', methods: ['GET'])]
    #[Template('AppVacReqBundle/ProtectedTimeOff/new.html.twig')]
    public function showAction(Request $request, $id)
    {
        if(
            false == $this->isGranted('ROLE_VACREQ_OBSERVER') &&
            false == $this->isGranted('ROLE_VACREQ_SUBMITTER') &&
            false == $this->isGranted('ROLE_VACREQ_PROXYSUBMITTER') &&
            false == $this->isGranted('ROLE_VACREQ_APPROVER') &&
            false == $this->isGranted('ROLE_VACREQ_SUPERVISOR')
        ) {
            return $this->redirect( $this->generateUrl('vacreq-nopermission') );
        }

        $em = $this->getDoctrine()->getManager();

        $entity = $em->getRepository(VacReqProtectedTimeOff::class)->find($id);

        if( !$entity ) {
            throw $this->createNotFoundException('Unable to find Protected Time Off Request by id='.$id);
        }

        if( false == $this->canReadProtected($entity) ) {
            return $this->redirect( $this->generateUrl('vacreq-nopermission') );
        }

        $cycle = 'show';

        $form = $this->createProtectedForm($entity,$cycle,$request);

        $vacreqProtectedUtil = $this->container->get('vacreq_protected_util');
        $summary = $vacreqProtectedUtil->getBalanceSummary($entity->getUser());

        return array(
            'entity' => $entity,
            'cycle' => $cycle,
            'form' => $form->createView(),
            'title' => "Protected Time Off Request",
            'summary' => $summary
        );
    }

    /**
     * Edit: admin can edit any request; the owner can edit while pending/canceled
     * (per VacReqPermissionVoter). Approvers use the status links to cancel.
     */
    #[Route(path: '/protected-time-off/edit/{id}', name: 'vacreq_protected_edit', methods: ['GET', 'POST'])]
    #[Template('AppVacReqBundle/ProtectedTimeOff/new.html.twig')]
    public function editAction(Request $request, $id) {
        $em = $this->getDoctrine()->getManager();
        $vacreqUtil = $this->container->get('vacreq_util');
        $user = $this->getUser();

        $entity = $em->getRepository(VacReqProtectedTimeOff::class)->find($id);

        if( !$entity ) {
            throw $this->createNotFoundException('Unable to find Protected Time Off Request by id='.$id);
        }

        //check permission
        if( false == $this->canUpdateProtected($entity) ) {
            $this->addFlash(
                'warning',
                "no permission to update this protected time off request."
            );
            return $this->redirect($this->generateUrl('vacreq-nopermission'));
        }

        $cycle = 'edit';
        $review = false;

        $event = NULL;
        $changedInfoArr = array();
        $originalStatus = $entity->getStatus();

        $form = $this->createProtectedForm($entity,$cycle,$request);

        $form->handleRequest($request);

        if( $form->isSubmitted() && $form->isValid() ) { //edit

            $res = $this->validateAndFinalizePeriods($entity);
            if( $res !== true ) {
                $form->addError(new FormError($res));
            } else {

                $status = $entity->getStatus();
                $statusChanged = ( $status && $originalStatus != $status );

                if( $statusChanged ) {
                    if( $status == "pending" ) {
                        $entity->setApprover(null);
                        $entity->setApprovedRejectDate(null);
                    }
                    if( $status == "approved" || $status == "rejected" ) {
                        $entity->setApprover($user);
                        $entity->setApprovedRejectDate(new \DateTime());
                    }
                    $entity->setExtraStatus(NULL);
                }

                $entity->setUpdateUser($user);
                $entity->setUpdateDate(new \DateTime());

                /////////////// Add event log on edit; must run before flush ///////////////
                $changedInfoArr = $vacreqUtil->setEventLogChanges($entity);

                $em->persist($entity);
                $em->flush();

                $break = "<br>";
                $eventType = 'Protected Time Off Request Updated';

                if( $statusChanged ) {
                    //send respond email to the submitter
                    $vacreqUtil->sendSingleRespondEmailToSubmitter($entity, $user, $status);

                    $event = "Request ID #" . $entity->getID() . " for " . $entity->getUser() .
                        " has been " . $status . " by " . $user . $break;

                    $this->addFlash(
                        'notice',
                        $event
                    );
                }

                //set event log for objects
                if( count($changedInfoArr) > 0 ) {
                    $event = "Updated Protected Time Off Request:".$break;
                    $event .= implode("<br>", $changedInfoArr);
                }

                if( $event ) {
                    $userSecUtil = $this->container->get('user_security_utility');
                    $userSecUtil->createUserEditEvent($this->getParameter('vacreq.sitename'), $event, $user, $entity, $request, $eventType);
                }

                return $this->redirectToRoute('vacreq_protected_show', array('id' => $entity->getId()));
            }
        }

        $vacreqProtectedUtil = $this->container->get('vacreq_protected_util');
        $summary = $vacreqProtectedUtil->getBalanceSummary($entity->getUser());

        return array(
            'entity' => $entity,
            'form' => $form->createView(),
            'cycle' => $cycle,
            'review' => $review,
            'title' => "Protected Time Off Request",
            'summary' => $summary,
        );
    }

    /**
     * Change status: canceled, pending, approved, rejected.
     * Owner (update permission) can only cancel or re-submit (pending);
     * approvers/admin (changestatus) can set any status.
     */
    #[Route(path: '/protected-time-off/status/{id}/{status}', name: 'vacreq_protected_status_change', methods: ['GET'])]
    public function statusAction(Request $request, $id, $status) {

        $logger = $this->container->get('logger');
        $em = $this->getDoctrine()->getManager();
        $user = $this->getUser();
        $vacreqUtil = $this->container->get('vacreq_util');

        $entity = $em->getRepository(VacReqProtectedTimeOff::class)->find($id);

        if( !$entity ) {
            throw $this->createNotFoundException('Unable to find Protected Time Off Request by id='.$id);
        }

        $requestName = $entity->getRequestName();
        $originalStatus = $entity->getStatus();

        /////////////// log status ////////////////////////
        $logger->notice("ProtectedTimeOffController statusAction: ".$entity->getId().": status=".$status."; set by user=".$user);
        /////////////// EOF log status ////////////////////////

        if( $this->canChangeStatusProtected($entity) ) {
            //Approvers can change status to anything
        } elseif( $this->canUpdateProtected($entity) ) {
            //Owner can only set status to: canceled, pending
            if( $status != "canceled" && $status != "pending" ) {
                //Flash
                $this->addFlash(
                    'warning',
                    "You can not change status of this ".$entity->getRequestName().
                    " with ID #".$entity->getId()." to ".$status
                );
                $logger->error($user." has no permission to change status to ".$status." for protected request ID #".$entity->getId());
                return $this->redirect($this->generateUrl('vacreq-nopermission'));
            }
        } else {
            //Flash
            $this->addFlash(
                'warning',
                "You can not change status of this ".$entity->getRequestName().
                " with ID #".$entity->getId()." to ".$status
            );
            $logger->error($user." has no permission to change status to ".$status." for protected request ID #".$entity->getId());
            return $this->redirect($this->generateUrl('vacreq-nopermission'));
        }

        if( $status && $originalStatus != $status ) {

            $entity->setStatus($status);

            if( $status == "pending" ) {
                $entity->setApprover(null);
                $entity->setApprovedRejectDate(null);
            }

            if( $status == "approved" || $status == "rejected" ) {
                $entity->setApprover($user);
                $entity->setApprovedRejectDate( new \DateTime());
            }

            $entity->setExtraStatus(NULL);

            $em->persist($entity);
            $em->flush();

            //send respond confirmation email
            if( $status == 'canceled' ) {
                //an email should be sent to approvers saying the user canceled the request
                $approversNameStr = $vacreqUtil->sendCancelEmailToApprovers( $entity, $user, $status );
            } else {
                $approversNameStr = null;
                $vacreqUtil->sendSingleRespondEmailToSubmitter( $entity, $user, $status );
            }

            $statusStr = $status;
            if( $status == 'pending' ) {
                $statusStr = 'set to Pending';
            }

            $event = ucwords($requestName)." ID #" . $entity->getId() . " for " . $entity->getUser() .
                " has been " . $statusStr . " by " . $user . ".<br>";

            if( $approversNameStr ) {
                $event .= " Confirmation email(s) have been sent to ".$approversNameStr.".";
            }

            //Flash
            $this->addFlash(
                'notice',
                $event
            );

            $eventType = 'Protected Time Off Request Updated';

            //Event Log
            $userSecUtil = $this->container->get('user_security_utility');
            $userSecUtil->createUserEditEvent($this->getParameter('vacreq.sitename'), $event, $user, $entity, $request, $eventType);
        }

        //redirect to myrequests for owner
        if( $entity->getUser()->getId() == $user->getId() ) {
            //if not admin or approver
            if( $vacreqUtil->isAdminSupervisorApprover($entity) === false ) {
                return $this->redirectToRoute("vacreq_myprotectedrequests");
            }
        }

        $url = $request->headers->get('referer');
        if( $url && strpos((string)$url, 'protected') !== false ) {
            return $this->redirect($url);
        }

        return $this->redirectToRoute('vacreq_protectedrequests');
    }

    /**
     * Admin summary: balance report per user who has at least one protected request.
     * Optional ?year=YYYY (defaults to current calendar year).
     */
    #[Route(path: '/protected-time-off/summary', name: 'vacreq_protected_summary', methods: ['GET'])]
    #[Template('AppVacReqBundle/ProtectedTimeOff/summary.html.twig')]
    public function summaryAction(Request $request)
    {
        if( false == $this->isGranted('ROLE_VACREQ_ADMIN') ) {
            return $this->redirect( $this->generateUrl('vacreq-nopermission') );
        }

        $em = $this->getDoctrine()->getManager();
        $vacreqProtectedUtil = $this->container->get('vacreq_protected_util');

        $year = $request->query->get('year');
        if( !$year || !preg_match('/^\d{4}$/',$year) ) {
            $year = (int)date('Y');
        }
        $year = (int)$year;

        //users with at least one non-canceled protected request in the year
        $repository = $em->getRepository(VacReqProtectedTimeOff::class);
        $dql = $repository->createQueryBuilder("request");
        $dql->select('DISTINCT user.id');
        $dql->leftJoin("request.user", "user");
        $dql->leftJoin("request.periods", "periods");
        $dql->where("request.status != 'canceled'");
        $dql->andWhere("YEAR(periods.startDate) = :year");
        $dql->setParameter('year', $year);
        $userIds = array();
        foreach( $dql->getQuery()->getResult() as $row ) {
            $userIds[] = $row['id'];
        }

        $summaryArr = array();
        if( count($userIds) > 0 ) {
            $userRepository = $em->getRepository(User::class);
            $dql = $userRepository->createQueryBuilder("user");
            $dql->select('user');
            $dql->leftJoin("user.infos", "infos")->addSelect("infos");
            $dql->where("user.id IN (:userIds)");
            $dql->orderBy("infos.lastName", "ASC");
            $dql->setParameter('userIds', $userIds);
            $users = $dql->getQuery()->getResult();

            foreach( $users as $subjectUser ) {
                $summaryArr[] = array(
                    'user' => $subjectUser,
                    'summary' => $vacreqProtectedUtil->getBalanceSummary($subjectUser,$year)
                );
            }
        }

        return array(
            'summaryArr' => $summaryArr,
            'year' => $year,
            'title' => "Protected Time Off Balance Summary (".$year.")",
        );
    }

    //delegates to vacreq_protected_util (also used by the templates as a twig global)
    public function canReadProtected( $entity ) {
        return $this->container->get('vacreq_protected_util')->canReadProtected($entity);
    }
    public function canUpdateProtected( $entity ) {
        return $this->container->get('vacreq_protected_util')->canUpdateProtected($entity);
    }
    public function canChangeStatusProtected( $entity ) {
        return $this->container->get('vacreq_protected_util')->canChangeStatusProtected($entity);
    }

    public function createProtectedForm($entity, $cycle, $request=null) {
        $vacreqUtil = $this->container->get('vacreq_util');
        $userServiceUtil = $this->container->get('user_service_utility');
        $em = $this->getDoctrine()->getManager();
        $user = $this->getUser();

        $params = array();
        $params['em'] = $em;
        $params['container'] = $this->container;
        $params['user'] = $entity->getUser();
        $params['cycle'] = $cycle;
        $params['review'] = false;
        $params['roleAdmin'] = $this->isGranted('ROLE_VACREQ_ADMIN');

        //groups the user can submit for: protected object permission plus
        //the same "create" permission used by vacation requests for backwards compatibility
        $groupParams = array();
        $groupParams['permissions'][] = array('objectStr'=>'VacReqProtectedTimeOff','actionStr'=>'create');
        $groupParams['permissions'][] = array('objectStr'=>'VacReqRequest','actionStr'=>'create');
        $organizationalInstitutions = $vacreqUtil->getGroupsByPermission($user,$groupParams);

        //include this request institution in the $organizationalInstitutions array
        $organizationalInstitutions = $vacreqUtil->addRequestInstitutionToOrgGroup( $entity, $organizationalInstitutions );

        $params['organizationalInstitutions'] = $userServiceUtil->flipArrayLabelValue($organizationalInstitutions);

        $disabled = false;
        $method = 'GET';

        if( $cycle == 'show' ) {
            $disabled = true;
        }

        if( $cycle == 'new' || $cycle == 'edit' ) {
            $method = 'POST';
        }

        $form = $this->createForm(
            VacReqProtectedTimeOffType::class,
            $entity,
            array(
                'form_custom_value' => $params,
                'disabled' => $disabled,
                'method' => $method,
            )
        );

        return $form;
    }

    public function sendConfirmationEmailToProtectedApprovers( $entity, $sendCopy=true ) {
        $vacreqUtil = $this->container->get('vacreq_util');
        $subject = $entity->getEmailSubject();
        $message = $this->createProtectedEmailBody($entity);
        return $vacreqUtil->sendGeneralEmailToApproversAndEmailUsers($entity,$subject,$message,$sendCopy);
    }

    public function createProtectedEmailBody( $entity, $addText=null ) {
        $break = "<br>";

        $submitter = $entity->getUser();

        $message = "Dear ###emailuser###," . $break.$break;

        $requestName = $entity->getRequestName();

        $message .= $submitter->getUsernameOptimal()." has submitted the ".$requestName." ID #".$entity->getId().".".
            $break."The request is automatically approved; no action is required.".
            " This is a notification for your records.";
        $message .= $break.$break.$entity->printRequest($this->container)."";

        $showRequestUrl = $this->container->get('router')->generate(
            'vacreq_protected_show',
            array(
                'id' => $entity->getId()
            ),
            UrlGeneratorInterface::ABSOLUTE_URL
        );
        $message .= $break . $break . "Please follow the link below to view this ".$requestName." ID #".$entity->getId().":" . $break;
        $message .= $showRequestUrl;

        $message .= $break.$break."**** PLEASE DO NOT REPLY TO THIS EMAIL ****";

        if( $addText ) {
            $message = $addText.$break.$break.$message;
        }

        return $message;
    }

}
