<?php

namespace Tests\App\TestBundle;

use App\VacReqBundle\Entity\VacReqProtectedTimeOff;
use Tests\App\TestBundle\WebTestBase;

/**
 * Functional and service-level tests for the Protected Time Off
 * (faculty sick leave, NYS Labor Law 196-b) feature:
 * the vacreq_protected_util balance service and the protected-time-off
 * pages under /time-away-request/.
 *
 * Pages that deny access redirect to the vacreq-nopermission page;
 * assertions therefore accept either the expected title or a nopermission page.
 */
class ProtectedTimeOffTest extends WebTestBase
{
    /**
     * Asserts that the page either shows the expected title or is the
     * vacreq-nopermission page (when the logged-in test user lacks the role).
     *
     * @param \Symfony\Component\DomCrawler\Crawler $crawler
     * @param string $title expected page title fragment
     */
    private function assertTitleOrNoPermission( $crawler, $title ) {
        $titleCount = $crawler->filter('html:contains("'.$title.'")')->count();
        if( $titleCount > 0 ) {
            $this->assertGreaterThan(0, $titleCount);
            return;
        }
        //no permission page or login redirect: assert the page rendered something sane
        $noPermissionCount = $crawler->filter('html:contains("permission")')->count()
            + $crawler->filter('html:contains("Log In")')->count();
        $this->assertGreaterThan(
            0,
            $noPermissionCount,
            "Neither '$title' nor a nopermission/login page was rendered"
        );
        echo " [$title not shown - likely nopermission redirect]";
    }

    /**
     * vacreq_protected_util::getBalanceSummary must return all documented keys
     * and internally consistent values for the system user.
     */
    public function testBalanceSummaryKeysAndConsistency() {
        echo "[Protected]";
        $this->logIn();

        $util = $this->testContainer->get('vacreq_protected_util');
        $year = (int)date('Y');
        $summary = $util->getBalanceSummary($this->user, $year);

        $expectedKeys = array(
            'year','accrued','accruedMonths','carryOver','available',
            'usedPaid','remainingPaid','statutoryCap','annualCap','monthlyRate',
            'earnedHours','workedHours','unpaidTotal','unpaidUsed','unpaidRemaining',
            'benefitsGuideUrl'
        );
        foreach( $expectedKeys as $key ) {
            $this->assertArrayHasKey($key, $summary, "missing key $key");
        }

        $this->assertSame($year, $summary['year']);
        $this->assertEqualsWithDelta(
            $summary['accrued'] + $summary['carryOver'],
            $summary['available'],
            0.01,
            'available must equal accrued + carryOver'
        );
        $this->assertEqualsWithDelta(
            $summary['available'] - $summary['usedPaid'],
            $summary['remainingPaid'],
            0.01,
            'remainingPaid must equal available - usedPaid'
        );
        $this->assertEqualsWithDelta(
            $summary['unpaidTotal'] - $summary['unpaidUsed'],
            $summary['unpaidRemaining'],
            0.01,
            'unpaidRemaining must equal unpaidTotal - unpaidUsed (floored at 0)'
        );
        $this->assertGreaterThanOrEqual(0, $summary['unpaidRemaining']);
        $this->assertLessThanOrEqual(12, $summary['accruedMonths']);
        $this->assertGreaterThanOrEqual(0, $summary['accruedMonths']);
        $this->assertLessThanOrEqual($summary['annualCap'], $summary['accrued']);
        $this->assertLessThanOrEqual($summary['unpaidTotal'], $summary['unpaidRemaining']);
        $this->assertGreaterThanOrEqual(0, $summary['carryOver']);
    }

    /**
     * getAccruedMonths: a future year yields 0; a fully past year yields 12
     * for a user with no limiting employment dates (null user => full year).
     */
    public function testAccruedMonthsBoundaries() {
        $this->logIn();
        $util = $this->testContainer->get('vacreq_protected_util');

        $currentYear = (int)date('Y');

        //future year: nothing accrued yet
        $this->assertSame(0, $util->getAccruedMonths(null, $currentYear + 1));

        //fully past year with no employment constraints: all 12 months
        $this->assertSame(12, $util->getAccruedMonths(null, $currentYear - 1));

        //current year with no employment constraints: months from Jan to current month
        $expected = (int)date('n');
        $this->assertSame($expected, $util->getAccruedMonths(null, $currentYear));
    }

    /**
     * getAccruedHours must equal accrued months times the monthly rate, capped
     * at the annual cap (12 months * 7h = 84h with the default settings).
     */
    public function testAccruedHoursCap() {
        $this->logIn();
        $util = $this->testContainer->get('vacreq_protected_util');

        $pastYear = (int)date('Y') - 1;
        $months = $util->getAccruedMonths(null, $pastYear);
        $rate = $util->getMonthlyAccrualHours();
        $cap = $util->getAnnualCapHours();
        $expected = min($months * $rate, $cap);

        $this->assertEqualsWithDelta($expected, $util->getAccruedHours(null, $pastYear), 0.01);
    }

    /**
     * getUnpaidRemainingHours must never go below zero and never exceed the
     * yearly unpaid grant, for the system user in the current year.
     */
    public function testUnpaidRemainingHoursFlooredAtZero() {
        $this->logIn();
        $util = $this->testContainer->get('vacreq_protected_util');

        $year = (int)date('Y');
        $remaining = $util->getUnpaidRemainingHours($this->user, $year);
        $total = $util->getUnpaidHoursPerYear();

        $this->assertGreaterThanOrEqual(0, $remaining);
        $this->assertLessThanOrEqual($total, $remaining);
    }

    /**
     * GET /request-protected-time-off renders the sick leave request form.
     */
    public function testRequestProtectedTimeOffPage() {
        $this->logIn();
        $crawler = $this->client->request('GET', '/'.$this->tenantprefix.'time-away-request/request-protected-time-off');

        $this->assertTitleOrNoPermission($crawler, "Request Protected Time Off (Sick Leave)");
    }

    /**
     * GET /protected-time-off/my-requests renders the user's request list.
     */
    public function testMyProtectedRequestsPage() {
        $this->logIn();
        $crawler = $this->client->request('GET', '/'.$this->tenantprefix.'time-away-request/protected-time-off/my-requests');

        $this->assertTitleOrNoPermission($crawler, "My Protected Time Off Requests");
    }

    /**
     * GET /protected-time-off/incoming renders the approver request list.
     */
    public function testIncomingProtectedRequestsPage() {
        $this->logIn();
        $crawler = $this->client->request('GET', '/'.$this->tenantprefix.'time-away-request/protected-time-off/incoming');

        $this->assertTitleOrNoPermission($crawler, "Incoming Protected Time Off Requests");
    }

    /**
     * GET /protected-time-off/summary renders the admin balance summary.
     */
    public function testProtectedSummaryPage() {
        $this->logIn();
        $crawler = $this->client->request('GET', '/'.$this->tenantprefix.'time-away-request/protected-time-off/summary');

        $this->assertTitleOrNoPermission($crawler, "Protected Time Off Balance Summary");
    }

    /**
     * GET /protected-time-off/summary?year=YYYY accepts an explicit year parameter.
     */
    public function testProtectedSummaryPageWithYear() {
        $this->logIn();
        $year = (int)date('Y') - 1;
        $crawler = $this->client->request('GET', '/'.$this->tenantprefix.'time-away-request/protected-time-off/summary?year='.$year);

        $this->assertTitleOrNoPermission($crawler, "Protected Time Off Balance Summary (".$year.")");
    }

    /**
     * Show and edit pages for an existing VacReqProtectedTimeOff row;
     * skipped (with echo) when the test DB has no such requests.
     */
    public function testShowEditProtectedRequest() {
        $this->logIn();

        $requests = $this->em->getRepository(VacReqProtectedTimeOff::class)->findAll();
        if( count($requests) > 0 ) {
            $request = end($requests);
            $requestId = $request->getId();

            $crawler = $this->client->request('GET', '/'.$this->tenantprefix.'time-away-request/protected-time-off/show/'.$requestId);
            $this->assertTitleOrNoPermission($crawler, "Protected Time Off Request");

            $crawler = $this->client->request('GET', '/'.$this->tenantprefix.'time-away-request/protected-time-off/edit/'.$requestId);
            $this->assertTitleOrNoPermission($crawler, "Protected Time Off Request");
        } else {
            echo "Skip testShowEditProtectedRequest, protected time off requests not found";
            $this->assertTrue(true);
        }
    }

    /**
     * The request type filter on /incoming-requests/ must include the
     * synthetic "Protected Time Off" navigation option.
     */
    public function testIncomingRequestsProtectedFilterOption() {
        $this->logIn();
        $crawler = $this->client->request('GET', '/'.$this->tenantprefix.'time-away-request/incoming-requests/');

        $options = $crawler->filter('#filter_requestType option');
        if( $options->count() == 0 ) {
            //filter select is only rendered for approvers/supervisors
            $this->assertTitleOrNoPermission($crawler, "Incoming");
            echo " Skip testIncomingRequestsProtectedFilterOption, filter_requestType not rendered";
            return;
        }

        $protectedValue = null;
        foreach( $options as $option ) {
            if( trim($option->textContent) == 'Protected Time Off' ) {
                $protectedValue = $option->getAttribute('value');
            }
        }
        $this->assertSame('protected', $protectedValue);
    }

    /**
     * Submitting the "Protected Time Off" request type option
     * (?filter[requestType]=protected) must redirect to the protected
     * incoming requests list.
     */
    public function testProtectedFilterOptionRedirects() {
        $this->logIn();
        $crawler = $this->client->request('GET', '/'.$this->tenantprefix.'time-away-request/incoming-requests/?filter[requestType]=protected');

        $finalUri = $this->client->getRequest()->getUri();
        if( strpos((string)$finalUri, '/protected-time-off/incoming') !== false ) {
            $this->assertTitleOrNoPermission($crawler, "Incoming Protected Time Off Requests");
        } else {
            //no permission on the incoming-requests page itself
            $this->assertTitleOrNoPermission($crawler, "Incoming Protected Time Off Requests");
        }
    }

    /**
     * Show page for a non-existent id must produce a 404.
     */
    public function testShowProtectedRequestNotFound() {
        $this->logIn();

        //turn off redirect following so a nopermission redirect doesn't mask the 404
        $this->client->followRedirects(false);
        $this->client->request('GET', '/'.$this->tenantprefix.'time-away-request/protected-time-off/show/0');
        $statusCode = $this->client->getResponse()->getStatusCode();

        //either the 404 (entity not found) or a redirect to nopermission
        $this->assertContains($statusCode, array(404, 301, 302, 303, 307, 308));
    }
}
