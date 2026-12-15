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

namespace App\FellAppBundle\Command;

use App\FellAppBundle\Entity\FellowshipApplication;
use App\UserdirectoryBundle\Entity\User;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Doctrine\ORM\EntityManagerInterface;

//Test command: triggers FellAppUtil::sendConfirmationEmailsOnApplicationPopulation
//for a given fellowship application from the command line/cron.
//Sends real confirmation emails to the application's directors and coordinators.
class TestConfirmationEmailCommand extends Command {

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
            ->setDescription('Test: send fellowship application confirmation emails (directors/coordinators) for a given application id')
            ->addArgument('applicationId', InputArgument::REQUIRED, 'Fellowship application ID')
            ->addArgument('userId', InputArgument::OPTIONAL, 'Applicant user ID (default: the application\'s user)');
    }

    //php bin/console fellapp:test-confirmation-email <applicationId> [userId] --env=prod
    protected function execute(InputInterface $input, OutputInterface $output) : int
    {

        $logger = $this->container->get('logger');
        $fellappUtil = $this->container->get('fellapp_util');

        $applicationId = $input->getArgument('applicationId');
        $userId = $input->getArgument('userId');

        $fellowshipApplication = $this->em->getRepository(FellowshipApplication::class)->find($applicationId);
        if( !$fellowshipApplication ) {
            $output->writeln("Fellowship application with ID $applicationId not found.");
            $logger->error("fellapp:test-confirmation-email: fellowship application with ID $applicationId not found");
            return Command::FAILURE;
        }

        $applicant = NULL;
        if( $userId ) {
            $applicant = $this->em->getRepository(User::class)->find($userId);
            if( !$applicant ) {
                $output->writeln("User with ID $userId not found.");
                $logger->error("fellapp:test-confirmation-email: user with ID $userId not found");
                return Command::FAILURE;
            }
        } else {
            $applicant = $fellowshipApplication->getUser();
        }
        if( !$applicant ) {
            $output->writeln("No applicant user found (application $applicationId has no user and no userId was given).");
            $logger->error("fellapp:test-confirmation-email: no applicant user for application ID $applicationId");
            return Command::FAILURE;
        }

        $output->writeln("Sending confirmation emails for fellowship application $applicationId, applicant ".$applicant->getUsernameShortest());
        $logger->notice("fellapp:test-confirmation-email: sending confirmation emails for application $applicationId");

        $fellappUtil->sendConfirmationEmailsOnApplicationPopulation($fellowshipApplication,$applicant);

        $output->writeln("Done.");
        $logger->notice("fellapp:test-confirmation-email: done for application $applicationId");

        return Command::SUCCESS;
    }
}
