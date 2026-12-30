<?php

namespace Tests\App\TestBundle;

use App\UserdirectoryBundle\Entity\User;
use Tests\App\TestBundle\WebTestBase;

/**
 * Read-only regression tests for VacReqUtil::getGroupsByPermission() and for the
 * away calendar (/time-away-request/away-calendar/ + the /fc-load-events feed).
 *
 * Covers two observed failures:
 *  - "Call to a member function getRoles() on null" (UserRepository.php) when
 *    getGroupsByPermission() was reached with a null user and an empty role
 *    lookup (e.g. a permission object that does not exist in the DB, or the
 *    changestatus-carryover parent-role fallback).
 *  - /fc-load-events returning 500 so FullCalendar rendered no events at all.
 *
 * All requests and service calls are read-only.
 */
class GroupsByPermissionCalendarTest extends WebTestBase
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
     * A null user with a permission object that does not exist in the DB must
     * return an array (possibly empty) instead of crashing with
     * "Call to a member function getRoles() on null".
     */
    public function testGetGroupsByPermissionNullUserUnknownObject() {
        echo "[GroupsByPermission]";
        $this->logIn();
        $vacreqUtil = $this->testContainer->get('vacreq_util');

        $params = array();
        $params['permissions'][] = array('objectStr'=>'VacReqProtectedTimeOff','actionStr'=>'changestatus');
        $res = $vacreqUtil->getGroupsByPermission(null, $params);

        $this->assertTrue(is_array($res));
    }

    /**
     * A null user reaching the changestatus-carryover parent-role fallback must
     * not crash (findUserParentRolesBySitePermissionObjectAction needs a user).
     */
    public function testGetGroupsByPermissionNullUserCarryover() {
        $this->logIn();
        $vacreqUtil = $this->testContainer->get('vacreq_util');

        $params = array();
        $params['permissions'][] = array('objectStr'=>'VacReqProtectedTimeOff','actionStr'=>'changestatus-carryover');
        $res = $vacreqUtil->getGroupsByPermission(null, $params);

        $this->assertTrue(is_array($res));
    }

    /**
     * A null user with asUser=true skips all role lookups and must return
     * an empty result instead of crashing.
     */
    public function testGetGroupsByPermissionNullUserAsUser() {
        $this->logIn();
        $vacreqUtil = $this->testContainer->get('vacreq_util');

        $params = array('asUser'=>true);
        $params['permissions'][] = array('objectStr'=>'VacReqRequest','actionStr'=>'create');
        $res = $vacreqUtil->getGroupsByPermission(null, $params);

        $this->assertTrue(is_array($res));
        $this->assertCount(0, $res);
    }

    /**
     * A null user (asUser=false) uses the global role lookup: the result must
     * be an array keyed by institution id (int-like keys, string values).
     */
    public function testGetGroupsByPermissionNullUserGlobalLookup() {
        $this->logIn();
        $vacreqUtil = $this->testContainer->get('vacreq_util');

        $params = array();
        $params['permissions'][] = array('objectStr'=>'VacReqRequest','actionStr'=>'create');
        $res = $vacreqUtil->getGroupsByPermission(null, $params);

        $this->assertTrue(is_array($res));
        foreach( $res as $instId => $instName ) {
            $this->assertTrue(
                is_int($instId) || ctype_digit((string)$instId),
                "institution key '$instId' must be an id, not a name"
            );
        }
    }

    /**
     * For a real user, the result is keyed by institution id and values are
     * institution display strings (or Institution objects with 'asObject').
     */
    public function testGetGroupsByPermissionRealUserShape() {
        $this->logIn();
        $vacreqUtil = $this->testContainer->get('vacreq_util');

        $params = array();
        $params['permissions'][] = array('objectStr'=>'VacReqRequest','actionStr'=>'changestatus');
        $res = $vacreqUtil->getGroupsByPermission($this->user, $params);

        $this->assertTrue(is_array($res));
        foreach( $res as $instId => $instName ) {
            $this->assertTrue(
                is_int($instId) || ctype_digit((string)$instId),
                "institution key '$instId' must be an id, not a name"
            );
        }
    }

    /**
     * getAllGroupsByUser must not crash when no supervisor exists for the user
     * (regression for "Undefined array key 0" in getClosestSupervisor).
     */
    public function testGetAllGroupsByUserNoSupervisor() {
        $this->logIn();
        $vacreqUtil = $this->testContainer->get('vacreq_util');

        $res = $vacreqUtil->getAllGroupsByUser($this->user);
        $this->assertTrue(is_array($res));
    }

    /**
     * GET /away-calendar/ renders the away calendar page.
     */
    public function testAwayCalendarPage() {
        $this->logIn();
        $crawler = $this->client->request('GET', '/'.$this->tenantprefix.'time-away-request/away-calendar/');

        $this->assertTitleOrNoPermission($crawler, "Away Calendar");
    }

    /**
     * GET /fc-load-events must return a JSON array of events (HTTP 200).
     * Regression: the feed used to 500 with "getRoles() on null", leaving the
     * calendar completely empty.
     */
    public function testCalendarEventFeedReturnsJson() {
        $this->logIn();
        $year = (int)date('Y');
        $this->client->request(
            'GET',
            '/fc-load-events?start='.$year.'-01-01&end='.$year.'-12-31&groupId='
        );

        $response = $this->client->getResponse();
        $this->assertSame(200, $response->getStatusCode(), 'fc-load-events must not error');

        $events = json_decode($response->getContent(), true);
        $this->assertTrue(is_array($events), 'fc-load-events must return a JSON array');
    }

    /**
     * With an authenticated session (shared scan_auth context), the feed must
     * include sick leave events the user may see, when such requests exist:
     * admin => all, approver => approver groups + own, submitter => own only.
     * Skipped gracefully when the test DB has no periods in the queried year.
     */
    public function testCalendarEventFeedProtectedVisibility() {
        $this->logIn();
        $year = (int)date('Y');
        $this->client->request(
            'GET',
            '/fc-load-events?start='.$year.'-01-01&end='.$year.'-12-31&groupId='
        );

        $response = $this->client->getResponse();
        $this->assertSame(200, $response->getStatusCode());
        $events = json_decode($response->getContent(), true);
        $this->assertTrue(is_array($events));

        //if the logged-in user owns an approved/pending protected request with a
        //period in this year, at least one "Protected Time Off" event must appear
        $own = $this->em->getRepository(\App\VacReqBundle\Entity\VacReqProtectedTimeOff::class)
            ->findBy(array('user' => $this->user));

        $expectsOwnEvent = false;
        foreach( $own as $request ) {
            if( !in_array($request->getStatus(), array('approved','pending')) ) {
                continue;
            }
            foreach( $request->getPeriods() as $period ) {
                $start = $period->getStartDate();
                if( $start && (int)$start->format('Y') == $year ) {
                    $expectsOwnEvent = true;
                }
            }
        }

        if( $expectsOwnEvent ) {
            $titles = '';
            foreach( $events as $event ) {
                $titles .= ($event['title'] ?? '') . "\n";
            }
            $this->assertStringContainsString(
                "Protected Time Off",
                $titles,
                "own sick leave must be visible on the away calendar feed"
            );
        } else {
            echo " [no own protected periods in $year - visibility check skipped]";
            $this->assertTrue(true);
        }
    }
}
