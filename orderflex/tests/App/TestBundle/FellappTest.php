<?php

namespace Tests\App\TestBundle;

use App\FellAppBundle\Entity\FellowshipApplication;
use App\UserdirectoryBundle\Entity\User;
use Tests\App\TestBundle\WebTestBase;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\BrowserKit\Cookie;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;


class FellappTest extends WebTestBase
{

    public function testLoginPageAction() {

        //$phpVersion = phpversion();
        //echo "[Fellapp,PHP=".$phpVersion."]";
        echo "[Fellapp]";
        
        //$this->getTestClient();

        $this->client->followRedirects();
        $crawler = $this->client->request('GET', '/'.$this->tenantprefix.'fellowship-applications/login');

        //$content = $this->client->getResponse()->getContent();
        //exit("content=$content");

        $this->assertGreaterThan(
            0,
            $crawler->filter('html:contains("Fellowship Applications")')->count()
        );
    }

//    public function testHomeAction() {
//        $this->logIn();
//
//        $this->client->followRedirects();
//
//        //?filter[startDates]=2022&filter[active]=1&filter[complete]=1&filter[interviewee]=1&filter[priority]=1&filter[accepted]=1&filter[acceptedandnotified]=1
//        $crawler = $this->client->request('GET', '/'.$this->tenantprefix.'fellowship-applications/?filter[startDates]=2022&filter[active]=1&filter[complete]=1&filter[interviewee]=1&filter[priority]=1&filter[accepted]=1&filter[acceptedandnotified]=1');
//        //$crawler = $this->client->request('GET', '/'.$this->tenantprefix.'fellowship-applications/?filter[startDates]=2022');
//
//
//        //$this->client->followRedirects();
//        //$crawler = $this->client->request('GET', '/'.$this->tenantprefix.'fellowship-applications/');
//
//        //$content = $this->client->getResponse()->getContent();
//        //exit("content=$content");
//
////        $this->assertGreaterThan(
////            0,
////            $crawler->filter('html:contains("Applications matching search criteria")')->count()
////        );
//        $this->assertGreaterThan(
//            0,
//            $crawler->filter('html:contains("Medical School")')->count()
//        );
//        $this->assertGreaterThan(
//            0,
//            $crawler->filter('html:contains("Residency")')->count()
//        );
//        $this->assertGreaterThan(
//            0,
//            $crawler->filter('html:contains("Filter")')->count()
//        );
//    }

    public function testFileDownloadAction() {
        $this->logIn();

        //echo "[Fellapp,testFileDownloadAction]";
        
        $googlesheetmanagement = $this->testContainer->get('fellapp_googlesheetmanagement');
        $googleService = $googlesheetmanagement->getGoogleService();
        if( $googleService ) {
            $fileContentsCount = $googlesheetmanagement->testFileDownload();

            $this->assertGreaterThan(
                0,
                $fileContentsCount
            );
        } else {
            echo "Skip testFileDownloadAction: Google service is not set up";
            return null;
        }
    }

    public function testEventLogAction() {
        $this->logIn();

        unset($_GET['sort']);
        $crawler = $this->client->request('GET', '/'.$this->tenantprefix.'fellowship-applications/event-log/');

        //$content = $this->client->getResponse()->getContent();
        //exit("content=$content");

        $this->assertGreaterThan(
            0,
            $crawler->filter('html:contains("Event Log showing")')->count()
        );
    }

    public function testAboutAction() {
        $this->logIn();
        $crawler = $this->client->request('GET', '/'.$this->tenantprefix.'fellowship-applications/about');
        $this->assertGreaterThan(
            0,
            $crawler->filter('html:contains("PHP_VERSION")')->count()
        );
        $this->assertGreaterThan(
            0,
            $crawler->filter('html:contains("Kernel")')->count()
        );
        $this->assertGreaterThan(
            0,
            $crawler->filter('html:contains("Symfony")')->count()
        );
        //$linkName = '/'.$this->tenantprefix.'translational-research/about';
        //$this->testGetLink($linkName,"Current Version");
        //$this->testGetLink($linkName);
    }

    public function testSiteSettingsAction() {
        $this->logIn();
        $crawler = $this->client->request('GET', '/'.$this->tenantprefix.'fellowship-applications/settings/');
        $this->assertGreaterThan(
            0,
            $crawler->filter('html:contains("Platform Settings")')->count()
        );
        $this->assertGreaterThan(
            0,
            $crawler->filter('html:contains("Miscellaneous")')->count()
        );
        $this->assertGreaterThan(
            0,
            $crawler->filter('html:contains("Populate Lists")')->count()
        );
    }

    public function testAuthorizedUsersAction() {
        $this->logIn();

        unset($_GET['sort']);
        $crawler = $this->client->request('GET', '/'.$this->tenantprefix.'fellowship-applications/authorized-users/');

        $this->assertGreaterThan(
            0,
            $crawler->filter('html:contains("Authorized Users")')->count()
        );
        $this->assertGreaterThan(
            0,
            $crawler->filter('html:contains("Add Authorized User")')->count()
        );
    }

    public function testProfileAction() {
        $this->logIn();
        $crawler = $this->client->request('GET', '/'.$this->tenantprefix.'fellowship-applications/user/1');
        $this->assertGreaterThan(
            0,
            $crawler->filter('html:contains("View Details")')->count()
        );
        $this->assertGreaterThan(
            0,
            $crawler->filter('html:contains("Preferred Contact Info")')->count()
        );
    }

    public function testAddNewFellapp() {
        $this->logIn();
        $crawler = $this->client->request('GET', '/'.$this->tenantprefix.'fellowship-applications/new/');
        $this->assertGreaterThan(
            0,
            $crawler->filter('html:contains("Application Receipt Date:")')->count()
        );
        $this->assertGreaterThan(
            0,
            $crawler->filter('html:contains("fellowshipApplicantData")')->count()
        );
        $this->assertGreaterThan(
            0,
            $crawler->filter('html:contains("Itinerary / Interview Schedule (Please upload PDFs to ensure proper integration in the Complete Application PDF)")')->count()
        );
        $this->assertGreaterThan(
            0,
            $crawler->filter('html:contains("Signature")')->count()
        );
    }

    public function testMyInterview() {
        $this->logIn();

        unset($_GET['sort']);
        $crawler = $this->client->request('GET', '/'.$this->tenantprefix.'fellowship-applications/my-interviewees/?filter[startDates]=2021&filter[active]=1&filter[complete]=1&filter[interviewee]=1&filter[priority]=1&filter[accepted]=1&filter[acceptedandnotified]=1');

//        $this->assertGreaterThan(
//            0,
//            $crawler->filter('html:contains("Last successful import:")')->count()
//        );
        $this->assertGreaterThan(
            0,
            $crawler->filter('html:contains("Fellowship Type")')->count()
        );
        $this->assertGreaterThan(
            0,
            $crawler->filter('html:contains("Medical / Graduate School")')->count()
        );
        $this->assertGreaterThan(
            0,
            $crawler->filter('html:contains("U1 [C1]")')->count()
        );
    }

    public function testSendRejectionEmail() {
        $this->logIn();

        unset($_GET['sort']);
        $crawler = $this->client->request('GET', '/'.$this->tenantprefix.'fellowship-applications/send-rejection-emails?filter[startDates]=2021&filter[active]=1&filter[complete]=1&filter[interviewee]=1&filter[priority]=1&filter[reject]=1');

        //$content = $this->client->getResponse()->getContent();
        //exit("content=$content");

        $this->assertGreaterThan(
            0,
            $crawler->filter('html:contains("Fellowship Type")')->count()
        );
        $this->assertGreaterThan(
            0,
            $crawler->filter('html:contains("Medical / Graduate School")')->count()
        );
        $this->assertGreaterThan(
            0,
            $crawler->filter('html:contains("U1 [C1]")')->count()
        );
    }

    public function testFellowshipSettings() {
        $this->logIn();

        $crawler = $this->client->request('GET', '/'.$this->tenantprefix.'fellowship-applications/fellowship-types-settings');

        $this->assertGreaterThan(
            0,
            $crawler->filter('html:contains("Please use this page to add or remove Directors, Coordinators and Interviewers for specific fellowship type")')->count()
        );
        $this->assertGreaterThan(
            0,
            $crawler->filter('html:contains("Add a New Fellowship Application Type")')->count()
        );
    }

    //TODO: PHPUnit\\Framework\\Error\\Deprecated(code: 8192): implode(): Passing glue string after array is deprecated. Swap the parameters at /opt/order-lab/orderflex/vendor/google/apiclient/src/Google/Http/REST.php:134)
    //TODO: use Google API v2
//    public function testFormConfig() {
//        $this->logIn();
//
//        $crawler = $this->client->request('GET', '/'.$this->tenantprefix.'fellowship-applications/form-status-and-appearance/edit');
//
//        $this->assertGreaterThan(
//            0,
//            $crawler->filter('html:contains("Accepting Submission")')->count()
//        );
//        $this->assertGreaterThan(
//            0,
//            $crawler->filter('html:contains("Fellowship Application Types")')->count()
//        );
//        $this->assertGreaterThan(
//            0,
//            $crawler->filter('html:contains("Current Configuration File on Google Drive")')->count()
//        );
//        $this->assertGreaterThan(
//            0,
//            $crawler->filter('html:contains("Link to the Application Page")')->count()
//        );
//    }

    public function testShowApplication() {
        $this->logIn();

        //$fellapps = $this->em->getRepository('AppFellAppBundle:FellowshipApplication')->findAll();
        $fellapps = $this->em->getRepository(FellowshipApplication::class)->findAll();

        if( count($fellapps) > 0 ) {
            $fellapp = end($fellapps);
            $fellappId = $fellapp->getId();
            echo "ShowID=$fellappId";
        } else {
            echo "Skip testShowApplication; There are no fellowship applications found";
            return null;
        }
        
        //Test Show
        $crawler = $this->client->request(
            'GET',
            '/'.$this->tenantprefix.'fellowship-applications/show/'.$fellappId
        );
        $targetUrl = $this->client->getRequest()->getUri();
        //echo "\n\n url=".'/'.$this->tenantprefix.'fellowship-applications/show/'.$fellappId."\n\n";
        //echo "\n\n targetUrl=$targetUrl";

//        $this->assertGreaterThan(
//            0,
//            $crawler->filter('html:contains("Download Application as a PDF")')->count()
//        );
        $this->assertGreaterThan(
            0,
            $crawler->filter('html:contains("fellowshipApplicantData")')->count()
        );
        $this->assertGreaterThan(
            0,
            $crawler->filter('html:contains("Signature")')->count()
        );
        $this->assertGreaterThan(
            0,
            $crawler->filter('html:contains("Edit")')->count()
        );


        //Test Edit
        $crawler = $this->client->request('GET', '/'.$this->tenantprefix.'fellowship-applications/edit/'.$fellappId);

        $this->assertGreaterThan(
            0,
            $crawler->filter('html:contains("Fellowship Application ID")')->count()
        );
        $this->assertGreaterThan(
            0,
            $crawler->filter('html:contains("Signature")')->count()
        );
        $this->assertGreaterThan(
            0,
            $crawler->filter('html:contains("Update")')->count()
        );
        $this->assertGreaterThan(
            0,
            $crawler->filter('html:contains("Cancel")')->count()
        );
    }

    //Test FellAppUtil::sendConfirmationEmailsOnApplicationPopulation:
    //sends real confirmation emails to the application's directors and coordinators,
    //the same path as the population-triggered send and the
    //fellapp:test-confirmation-email console command.
    //Note: sends real emails to the addresses found in the DB.
    //php vendor/bin/phpunit --filter testSendConfirmationEmailsOnApplicationPopulation tests/App/TestBundle/FellappTest.php
//    public function testSendConfirmationEmailsOnApplicationPopulation() {
//        $this->logIn();
//
//        $fellappUtil = $this->testContainer->get('fellapp_util');
//        $userSecUtil = $this->testContainer->get('user_security_utility');
//
//        //find applicationId from existing fellowship applications.
//        //the email path requires fellowshipSubspecialty, startDate and createDate to be non-null
//        $fellapps = $this->em->getRepository(FellowshipApplication::class)->findAll();
//
//        $fellowshipApplication = null;
//        foreach( $fellapps as $fellapp ) {
//            if( $fellapp->getFellowshipSubspecialty() && $fellapp->getStartDate() && $fellapp->getCreatedate() ) {
//            //if( $fellapp->getFellowshipSubspecialty() ) {
//                $coordinatorEmails = $fellappUtil->getCoordinatorsOfFellAppEmails($fellapp);
//                $directorEmails = $fellappUtil->getDirectorsOfFellAppEmails($fellapp);
//                echo $fellapp->getId().
//                    ': $coordinatorEmails='.implode(',',$coordinatorEmails).
//                    ', $directorEmails='.implode(',',$directorEmails).
//                    "; \n";
//                if( $coordinatorEmails || $directorEmails ) {
//                    $fellowshipApplication = $fellapp;
//                    break;
//                }
//            }
//        }
//
//        if( !$fellowshipApplication ) {
//            echo "Skip testSendConfirmationEmailsOnApplicationPopulation; no fellowship application with fellowshipSubspecialty, startDate and createDate found";
//            $this->markTestSkipped('No suitable fellowship application found');
//        }
//
//        //use the system user as the applicant
//        //$applicant = $this->em->getRepository(User::class)->findOneByPrimaryPublicUserId('fellapp_public_submitter');
//        //if( !$applicant ) {
//        //    $applicant = $userSecUtil->findSystemUser();
//        //}
//        $applicant = $userSecUtil->findSystemUser();
//        if( !$applicant ) {
//            echo "Skip testSendConfirmationEmailsOnApplicationPopulation; no system user found";
//            $this->markTestSkipped('No system user found');
//        }
//
//        echo "testing sendConfirmationEmailsOnApplicationPopulation for applicationId=".$fellowshipApplication->getId().", applicant=".$applicant->getUsernameShortest();
//
//        $fellappUtil->sendConfirmationEmailsOnApplicationPopulation($fellowshipApplication,$applicant);
//
//        $this->assertTrue(true);
//    }
}
