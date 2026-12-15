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

        $failedProjects = array();
        foreach($transferDatas as $transferData) {

            //project queue rows only (transfer queue can hold other entity types)
            if( $transferData->getClassName() !== Project::class ) {
                continue;
            }

            //localId is the entity's id on this server
            $project = $this->em->getRepository(Project::class)->find($transferData->getLocalId());
            if( !$project ) {
                continue;
            }

            $createDate = $project->getCreateDate();
            if( $createDate && $createDate > $threshold ) {
                continue;
            }

            $failedProjects[] = $project;

            $isInquiry = $project->getProjectSpecialtyStr() === 'INQUIRY';
            $typeStr = $isInquiry ? 'inquiry' : 'request';
            $projectId = $project->getOid() ? $project->getOid() : $project->getId();
            $state = $project->getState();

            $timeStr = $createDate ? $createDate->format('H:i') : 'N/A';
            $dateStr = $createDate ? $createDate->format('m/d/Y') : 'N/A';

            $resStr = "Project $typeStr #$projectId (state=$state, submitted $timeStr $dateStr) is not retrieved by $destinationServer";
            $output->writeln($resStr);
            $logger->warning("Failed project transfer: ".$resStr);
        }

        $count = count($failedProjects);
        if( $count == 0 ) {
            $output->writeln("No failed project transfers found.");
            $logger->notice("Cron failed-project-transfer: no failed project transfers found");
        } else {
            $output->writeln("Found $count failed project transfer(s); sending admin alert email.");

            //one summary email to all transres admins
            $router = $transresUtil->getRequestContextRouter();
            $managerUrl = $router->generate('employees_interface_manager',array(),UrlGeneratorInterface::ABSOLUTE_URL);
            $managerUrl = '<a href="'.$managerUrl.'">'.$managerUrl.'</a>';

            $emailSubject = "$count CTP project(s) have been received by $sourceServer but not retrieved via syncing";

            $emailBody =
                "$count TRP/CTP project(s) have been received by $sourceServer but have not been marked as retrieved"
                . " by the syncing process that delivers them to the corresponding intranet server $destinationServer."
                . "<br><br>To view the failed transfers please visit the Transfer Interface Manager:"
                . "<br><br>$managerUrl";

            $adminEmails = $transresUtil->getTransResAdminEmails(null,true,true); //all transres admins
            $senderEmail = $transresUtil->getTransresSiteProjectParameter('fromEmail');

            //                    $emails, $subject, $message, $ccs=null, $fromEmail=null
            $emailUtil->sendEmail($adminEmails,$emailSubject,$emailBody,null,$senderEmail);

            $logger->notice("Cron failed-project-transfer: found $count failed project transfer(s)");
        }

        return Command::SUCCESS;
    }

}
