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
use App\VacReqBundle\Form\TimeAwayPeriodsType;
use Symfony\Bridge\Twig\Attribute\Template;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\HttpFoundation\Request;

//vacreq site
//"Request protected time off" page to track faculty sick leave.
//Mock up only: the Submit button does nothing, nothing is persisted.

class ProtectedTimeOffController extends OrderAbstractController
{

    #[Route(path: '/request-protected-time-off', name: 'vacreq_request_protected_time_off', methods: ['GET', 'POST'])]
    #[Template('AppVacReqBundle/ProtectedTimeOff/new.html.twig')]
    public function requestProtectedTimeOffAction(Request $request)
    {
        if( false == $this->isGranted('ROLE_VACREQ_ADMIN') && false == $this->isGranted('ROLE_VACREQ_APPROVER_EXECUTIVE') ) {
            return $this->redirect( $this->generateUrl('vacreq-nopermission') );
        }

        //start with one empty period subsection; more are added in JS via the form prototype
        $form = $this->createForm(TimeAwayPeriodsType::class, array('periods' => array(array())));

        return array(
            'form' => $form->createView(),
            'title' => 'Request protected time off',
            'cycle' => 'new',
        );
    }
}
