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

namespace App\TranslationalResearchBundle\Command;

use App\TranslationalResearchBundle\Entity\Project;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Doctrine\ORM\EntityManagerInterface;

class FailedProjectTransferCronCommand extends Command {

    private $container;
    private $em;

    public function __construct(ContainerInterface $container, EntityManagerInterface $em)
    {
        parent::__construct();

        $this->container = $container;
        $this->em = $em;
    }

    protected function configure() : void
    {
        $this
            ->setDescription('Show projects submitted on this (public) server that were not retrieved by the intranet server via syncing, and alert project admins by email');
    }

    //php bin/console cron:failed-project-transfer --env=prod
    protected function execute_orig(InputInterface $input, OutputInterface $output) : int
    {

        $logger = $this->container->get('logger');

        $transresUtil = $this->container->get('transres_util');
        $interfaceTransferUtil = $this->container->get('interface_transfer_utility');
        $emailUtil = $this->container->get('user_mailer_utility');

        //Failed transfer = submitted project that was never confirmed retrieved:
        //globalId is stamped on the project only by the master's confirmation
        //(also catches projects that never entered the transfer queue).
        //Only flag submissions older than 60 minutes - freshly submitted
        //projects are still pending the next scheduled sync
        $minAgeMinutes = 60;
        $candidates = $this->em->getRepository(Project::class)->createQueryBuilder('p')
            ->where("p.state = 'irb_review' OR p.state = 'final_review'")
            ->andWhere('p.globalId IS NULL')
            ->andWhere('p.createDate <= :threshold')
            ->setParameter('threshold', new \DateTime("-".$minAgeMinutes." minutes"))
            ->getQuery()->getResult();

        //source/destination server names come from the transfer interface
        //configuration (InterfaceTransferList) - not hardcoded
        $sourceServer = NULL;
        $destinationServer = NULL;
        $interfaceTransfer = NULL;
        if( count($candidates) > 0 ) {
            $interfaceTransfer = $interfaceTransferUtil->getInterfaceTransferByEntity($candidates[0]);
        }
        if( $interfaceTransfer ) {
            $sourceServer = $interfaceTransfer->getTransferSource();
            $destinationServer = $interfaceTransfer->getTransferDestination();
        }
        if( !$sourceServer ) {
            $sourceServer = 'the public server';
        }
        if( !$destinationServer ) {
            $destinationServer = 'the intranet server';
        }

        $failedProjects = array();
        foreach($candidates as $project) {

            //same transferable-state gate as sendSlavetoMasterTransfer:
            //regular projects (irb_review) and INQUIRY projects (final_review)
            $isInquiry = $project->getProjectSpecialtyStr() === 'INQUIRY';
            $state = $project->getState();
            if( !($state === 'irb_review' || ($isInquiry && $state === 'final_review')) ) {
                continue;
            }

            $failedProjects[] = $project;

            $typeStr = $isInquiry ? 'inquiry' : 'request';
            $projectId = $project->getOid() ? $project->getOid() : $project->getId();

            $createDate = $project->getCreateDate();
            $timeStr = $createDate ? $createDate->format('H:i') : 'N/A';
            $dateStr = $createDate ? $createDate->format('m/d/Y') : 'N/A';

            $projectUrl = $transresUtil->getProjectShowUrl($project);

            $resStr = "Project $typeStr #$projectId (state=$state, submitted $timeStr $dateStr) is not retrieved by $destinationServer";
            $output->writeln($resStr);
            $logger->warning("Failed project transfer: ".$resStr);

            $emailSubject = "CTP project $typeStr #$projectId has been received by $sourceServer but not retrieved via syncing since being received at $timeStr on $dateStr";

            $emailBody =
                "Project $typeStr #$projectId has been received at $timeStr on $dateStr by $sourceServer."
                . "<br><br>To view the request of the $typeStr please visit:"
                . "<br><br>$projectUrl"
                . "<br><br>This $typeStr has not been marked as retrieved by the syncing process that delivers it to the corresponding intranet server $destinationServer";

            $adminEmails = $transresUtil->getTransResAdminEmails($project,true,true); //failed project transfer alert
            $senderEmail = $transresUtil->getTransresSiteProjectParameter('fromEmail',$project);

            //                    $emails, $subject, $message, $ccs=null, $fromEmail=null
            $emailUtil->sendEmail($adminEmails,$emailSubject,$emailBody,null,$senderEmail);
        }

        $count = count($failedProjects);
        if( $count == 0 ) {
            $output->writeln("No failed project transfers found.");
            $logger->notice("Cron failed-project-transfer: no failed project transfers found");
        } else {
            $output->writeln("Found $count failed project transfer(s); admin alert emails sent.");
            $logger->notice("Cron failed-project-transfer: found $count failed project transfer(s)");
        }

        return Command::SUCCESS;
    }

    //php bin/console cron:failed-project-transfer --env=prod
    protected function execute(InputInterface $input, OutputInterface $output) : int
    {

        $logger = $this->container->get('logger');

        $transresUtil = $this->container->get('transres_util');
        $interfaceTransferUtil = $this->container->get('interface_transfer_utility');
        $emailUtil = $this->container->get('user_mailer_utility');
        $userSecUtil = $this->container->get('user_security_utility');
        $userUtil = $this->container->get('user_utility');
        $userTenantUtil = $this->container->get('user_tenant_utility');

        //Failed transfer = TransferData queue row explicitly marked 'Failed'
        //by the syncing process
        //$transferDatas = $interfaceTransferUtil->getTransfers("Failed",$paginator=false,$request=null);
        $transferDatas = $interfaceTransferUtil->getTransfers(null,$paginator=false,$request=null);

        //Only flag submissions older than 60 minutes - freshly submitted
        //projects are still pending the next scheduled sync
        $minAgeMinutes = 60;
        $threshold = new \DateTime("-".$minAgeMinutes." minutes");

        //source/destination server names come from the transfer interface
        //configuration (InterfaceTransferList) - not hardcoded
        $sourceServer = 'the public server';
        $destinationServer = 'the intranet server';
        if( count($transferDatas) > 0 ) {
            $interfaceTransfer = $transferDatas[0]->getInterfaceTransfer();
            if( $interfaceTransfer ) {
                if( $interfaceTransfer->getTransferSource() ) {
                    $sourceServer = $interfaceTransfer->getTransferSource();
                }
                if( $interfaceTransfer->getTransferDestination() ) {
                    $destinationServer = $interfaceTransfer->getTransferDestination();
                }
            }
        }

        //group failed projects by specialty + recipients + sender:
        //toEmails (specialty admin reviewers) and senderEmail (per-specialty
        //'fromEmail' site parameter) can be different for each project specialty,
        //so each distinct group gets its own summary email
        $groups = array();
        $totalCount = 0;
        foreach($transferDatas as $transferData) {

            //project queue rows only (transfer queue can hold other entity types)
            if( $transferData->getClassName() !== Project::class ) {
                continue;
            }

            //localId is the entity's id on this server
            $project = $this->em->getRepository(Project::class)->find($transferData->getLocalId());
            if (!$project) {
                continue;
            }

            $createDate = $project->getCreateDate();

            //not retrieved = not marked 'Completed' by the master's confirmation
            if( 0 ) {
                //('Ready' queue rows older than the grace window and 'Failed' rows both count)
                $transferStatus = $transferData->getTransferStatus();
                $statusName = $transferStatus ? $transferStatus->getName() : '';
                if (strtolower((string)$statusName) === 'completed') {
                    continue;
                }

                if ($createDate && $createDate > $threshold) {
                    continue;
                }
            }

            $totalCount++;

            $isInquiry = $project->getProjectSpecialtyStr() === 'INQUIRY';
            $typeStr = $isInquiry ? 'inquiry' : 'request';
            $projectId = $project->getOid() ? $project->getOid() : $project->getId();
            $state = $project->getState();

            $timeStr = $createDate ? $createDate->format('H:i') : 'N/A';
            $dateStr = $createDate ? $createDate->format('m/d/Y') : 'N/A';

            $specialtyStr = $project->getProjectSpecialtyStr();
            if( !$specialtyStr ) {
                $specialtyStr = 'default';
            }

            $projectToEmails = $transresUtil->getTransResAdminEmails($project,true,true); //specialty admins
            $projectToEmailsStr = is_array($projectToEmails) ? implode(',', $projectToEmails) : (string)$projectToEmails;
            $projectSenderEmails = $transresUtil->getTransresSiteProjectParameter('fromEmail',$project);

            $resStr = "Project $typeStr #$projectId (state=$state, submitted $timeStr $dateStr) is not retrieved by $destinationServer";
            $output->writeln($resStr);
            $logger->warning("Failed project transfer: ".$resStr);

            $groupKey = $specialtyStr."|".$projectToEmailsStr."|".$projectSenderEmails;
            if( !isset($groups[$groupKey]) ) {
                $groups[$groupKey] = array(
                    'specialty' => $specialtyStr,
                    'toEmails' => $projectToEmails,
                    'senderEmails' => $projectSenderEmails,
                    'projects' => array()
                );
            }
            $groups[$groupKey]['projects'][] = $resStr;
        }//foreach

        if( count($groups) == 0 ) {
            $output->writeln("No failed project transfers found.");
            $logger->notice("Cron failed-project-transfer: no failed project transfers found");
        }

        //one summary email per specialty group
        foreach($groups as $groupKey=>$resData) {
            $specialtyStr = $resData['specialty'];
            $projectToEmails = $resData['toEmails'];
            $projectSenderEmails = $resData['senderEmails'];

            if( !$projectToEmails ) {
                $projectToEmails = $projectSenderEmails;
            }
            if( !$projectToEmails ) {
                $projectToEmails = $userSecUtil->getSiteSettingParameter('siteEmail');;
            }

            $projectListStr = implode("<br>", $resData['projects']);
            $count = count($resData['projects']);

            $output->writeln("Found $count failed project transfer(s) for specialty $specialtyStr; sending admin alert email.");

            $tenantUrlBase = $userTenantUtil->getTenantUrlBase();
            //echo '$tenantUrlBase='.$tenantUrlBase.'<br>';

            //$url = $userUtil->getRealSchemeAndHttpHost($request);
            //echo '$url='.$url.'<br>';

            //$router = $transresUtil->getRequestContextRouter();
            //$managerUrl = $router->generate('employees_interface_manager', array(), UrlGeneratorInterface::ABSOLUTE_URL);
            //echo '1 $managerUrl='.$managerUrl.'<br>';
            //getRealScheme
            //getRealSchemeAndHttpHost
            //$managerUrl = $userUtil->getRealSchemeUrl($managerUrl);
            //routerGenerateWrapper

            //$paramArr = array();
            //$managerUrl = $userTenantUtil->routerGenerateWrapper(
            //    'employees_interface_manager',
            //    $paramArr,
            //    $replaceContext=true
            //);
            //echo '2! $managerUrl='.$managerUrl.'<br>';

            //$managerUrl = $userTenantUtil->routerGenerateExternalChanelWrapper(
            //    'employees_interface_manager',
            //    array()
            //);
            //echo '3! $managerUrl='.$managerUrl.'<br>';

            //working combination:
            //host from liveSiteRootUrl site param (via getRequestContextRouter,
            //which now also normalizes a missing scheme), baseUrl from tenantUrlBase,
            //scheme from urlConnectionChannel site param (external channel = https)
            $router = $transresUtil->getRequestContextRouter();
            $context = $router->getContext();
            if( $tenantUrlBase ) {
                $context->setBaseUrl('/'.trim($tenantUrlBase,'/'));
            }
            $urlConnectionChannel = $userSecUtil->getSiteSettingParameter('urlConnectionChannel');
            if( $urlConnectionChannel ) {
                $context->setScheme($urlConnectionChannel);
            }
            $managerUrl = $router->generate('employees_interface_manager', array(), UrlGeneratorInterface::ABSOLUTE_URL);
            echo '4! $managerUrl='.$managerUrl.'<br>';

            //working combination (route is restricted to schemes=['%connection_channel%']=http,
            //so use NETWORK_PATH + urlConnectionChannel prefix like routerGenerateExternalChanelWrapper):
            //host: liveSiteRootUrl site param; fallback - transfer source server name (view.online)
            $router = $transresUtil->getRequestContextRouter();
            $context = $router->getContext();
            if( $context->getHost() === 'localhost' && $sourceServer && strpos($sourceServer,' ') === false ) {
                $sourceHost = strpos($sourceServer,'://') !== false ? $sourceServer : 'http://'.$sourceServer;
                $sourceHost = parse_url($sourceHost, PHP_URL_HOST);
                if( $sourceHost ) {
                    $context->setHost($sourceHost);
                }
            }
            if( $tenantUrlBase ) {
                $context->setBaseUrl('/'.trim($tenantUrlBase,'/'));
            }
            $managerUrl = $router->generate('employees_interface_manager', array(), UrlGeneratorInterface::NETWORK_PATH); // //host/c/wcm/pathology/directory/transfer-manager
            $urlConnectionChannel = $userSecUtil->getSiteSettingParameter('urlConnectionChannel');
            if( $urlConnectionChannel ) {
                $managerUrl = $urlConnectionChannel . ':' . $managerUrl;
            }
            //echo '5! $managerUrl='.$managerUrl.'<br>';

            //$managerUrl = str_replace("http://localhost/", "http://localhost/" . $tenantUrlBase . "/", $managerUrl);
            //exit('exit $managerUrl='.$managerUrl);

            $managerUrl = '<a href="' . $managerUrl . '">' . $managerUrl . '</a>';

            $emailSubject = "$count CTP $specialtyStr project(s) have been received by $sourceServer but not retrieved via syncing";

            $emailBody =
                "$count TRP/CTP $specialtyStr project(s) have been received by $sourceServer but have not been marked as retrieved"
                . " by the syncing process that delivers them to the corresponding intranet server $destinationServer."
                . "<br><br>To view the failed transfers please visit the Transfer Interface Manager:"
                . "<br><br>$managerUrl"
                . "<br><br>$projectListStr";

            //                    $emails, $subject, $message, $ccs=null, $fromEmail=null
            $emailUtil->sendEmail($projectToEmails, $emailSubject, $emailBody, null, $projectSenderEmails);
        }//foreach

        if( $totalCount > 0 ) {
            $logger->notice("Cron failed-project-transfer: found $totalCount failed project transfer(s)");
        }

        return Command::SUCCESS;
    }

}
