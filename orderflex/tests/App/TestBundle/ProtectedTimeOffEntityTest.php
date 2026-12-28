<?php

namespace Tests\App\TestBundle;

use App\VacReqBundle\Controller\ProtectedTimeOffController;
use App\VacReqBundle\Entity\VacReqProtectedPeriod;
use App\VacReqBundle\Entity\VacReqProtectedTimeOff;
use App\UserdirectoryBundle\Entity\User;
use PHPUnit\Framework\TestCase;

/**
 * Pure unit tests for the Protected Time Off (faculty sick leave, NYS Labor Law 196-b)
 * entities VacReqProtectedTimeOff and VacReqProtectedPeriod, plus the container-free
 * period validation logic ProtectedTimeOffController::validateAndFinalizePeriods().
 *
 * No kernel or database is required: all tested methods are pure PHP logic.
 */
class ProtectedTimeOffEntityTest extends TestCase
{
    /**
     * Builds a period entity with the given date/time fields.
     *
     * @param string|null $startDate 'Y-m-d' or null
     * @param string|null $startTime 'HH:MM' or null
     * @param string|null $endDate 'Y-m-d' or null
     * @param string|null $endTime 'HH:MM' or null
     * @return VacReqProtectedPeriod
     */
    private function makePeriod( $startDate, $startTime, $endDate, $endTime ) {
        $period = new VacReqProtectedPeriod();
        if( $startDate ) {
            $period->setStartDate(new \DateTime($startDate));
        }
        if( $startTime ) {
            $period->setStartTime($startTime);
        }
        if( $endDate ) {
            $period->setEndDate(new \DateTime($endDate));
        }
        if( $endTime ) {
            $period->setEndTime($endTime);
        }
        return $period;
    }

    /**
     * getStartDateTime() must return null when no start date is set.
     */
    public function testPeriodStartDateTimeNullWithoutStartDate() {
        echo "[ProtectedEntity]";
        $period = new VacReqProtectedPeriod();
        $period->setStartTime("09:00");
        $this->assertNull($period->getStartDateTime());
    }

    /**
     * getEndDateTime() must return null when no end date is set.
     */
    public function testPeriodEndDateTimeNullWithoutEndDate() {
        $period = new VacReqProtectedPeriod();
        $period->setEndTime("17:00");
        $this->assertNull($period->getEndDateTime());
    }

    /**
     * Missing times must default to "00:00" for start and "23:59" for end.
     */
    public function testPeriodDateTimeDefaultsWhenTimesMissing() {
        $period = $this->makePeriod("2024-03-01", null, "2024-03-02", null);
        $this->assertEquals("2024-03-01 00:00", $period->getStartDateTime()->format('Y-m-d H:i'));
        $this->assertEquals("2024-03-02 23:59", $period->getEndDateTime()->format('Y-m-d H:i'));
    }

    /**
     * Provided times must be used verbatim in the combined datetimes.
     */
    public function testPeriodDateTimeUsesProvidedTimes() {
        $period = $this->makePeriod("2024-03-01", "09:30", "2024-03-01", "12:45");
        $this->assertEquals("2024-03-01 09:30", $period->getStartDateTime()->format('Y-m-d H:i'));
        $this->assertEquals("2024-03-01 12:45", $period->getEndDateTime()->format('Y-m-d H:i'));
    }

    /**
     * Same-day 9:00-17:00 period must compute to exactly 8.0 hours.
     */
    public function testRecalculateQuantityHoursSameDay() {
        $period = $this->makePeriod("2024-03-01", "09:00", "2024-03-01", "17:00");
        $this->assertSame(8.0, $period->recalculateQuantityHours());
        $this->assertSame(8.0, $period->getQuantityHours());
    }

    /**
     * An overnight period spanning midnight must accumulate hours across days.
     */
    public function testRecalculateQuantityHoursOvernight() {
        $period = $this->makePeriod("2024-03-01", "20:00", "2024-03-02", "04:00");
        $this->assertSame(8.0, $period->recalculateQuantityHours());
    }

    /**
     * A multi-day period (no times -> 00:00 to 23:59) must accumulate full days.
     */
    public function testRecalculateQuantityHoursMultiDayDefaultTimes() {
        $period = $this->makePeriod("2024-03-01", null, "2024-03-03", null);
        // 2024-03-01 00:00 to 2024-03-03 23:59 = 71.98 h (23:59 end boundary)
        $this->assertEqualsWithDelta(71.98, $period->recalculateQuantityHours(), 0.01);
    }

    /**
     * Fractional hours must be rounded to two decimals.
     */
    public function testRecalculateQuantityHoursFractional() {
        $period = $this->makePeriod("2024-03-01", "09:00", "2024-03-01", "09:30");
        $this->assertSame(0.5, $period->recalculateQuantityHours());
    }

    /**
     * An incomplete period (missing end date) must yield null quantityHours.
     */
    public function testRecalculateQuantityHoursIncomplete() {
        $period = $this->makePeriod("2024-03-01", "09:00", null, null);
        $this->assertNull($period->recalculateQuantityHours());
        $this->assertNull($period->getQuantityHours());
    }

    /**
     * A fully populated period with end after start is valid.
     */
    public function testIsValidPeriodTrue() {
        $period = $this->makePeriod("2024-03-01", "09:00", "2024-03-01", "17:00");
        $this->assertTrue($period->isValidPeriod());
    }

    /**
     * Missing dates make a period invalid.
     */
    public function testIsValidPeriodFalseMissingDates() {
        $this->assertFalse((new VacReqProtectedPeriod())->isValidPeriod());

        $period = $this->makePeriod("2024-03-01", "09:00", null, null);
        $this->assertFalse($period->isValidPeriod());
    }

    /**
     * An end datetime before the start datetime is invalid.
     */
    public function testIsValidPeriodFalseEndBeforeStart() {
        $period = $this->makePeriod("2024-03-02", "09:00", "2024-03-01", "17:00");
        $this->assertFalse($period->isValidPeriod());
    }

    /**
     * An end datetime equal to the start datetime is invalid (end must be strictly after).
     */
    public function testIsValidPeriodFalseEndEqualsStart() {
        $period = $this->makePeriod("2024-03-01", "09:00", "2024-03-01", "09:00");
        $this->assertFalse($period->isValidPeriod());
    }

    /**
     * __toString() must render "From mm/dd/YYYY HH:ii to mm/dd/YYYY HH:ii (N hours)".
     */
    public function testPeriodToString() {
        $period = $this->makePeriod("2022-06-27", "09:00", "2022-06-28", "17:00");
        $period->recalculateQuantityHours();
        $this->assertSame(
            "From 06/27/2022 09:00 to 06/28/2022 17:00 (32 hours)",
            (string)$period
        );
    }

    /**
     * The request constructor must auto-approve and stamp createDate.
     */
    public function testRequestConstructorAutoApproves() {
        $entity = new VacReqProtectedTimeOff();
        $this->assertSame('approved', $entity->getStatus());
        $this->assertInstanceOf(\DateTime::class, $entity->getCreateDate());
        $this->assertNull($entity->getUser());
        $this->assertNull($entity->getSubmitter());
        $this->assertCount(0, $entity->getPeriods());
    }

    /**
     * Passing a user to the constructor must populate both user and submitter.
     */
    public function testRequestConstructorSetsUserAndSubmitter() {
        $user = new User();
        $entity = new VacReqProtectedTimeOff($user);
        $this->assertSame($user, $entity->getUser());
        $this->assertSame($user, $entity->getSubmitter());
    }

    /**
     * addPeriod must back-reference the request on the period and dedupe;
     * removePeriod must drop it from the collection.
     */
    public function testAddAndRemovePeriod() {
        $entity = new VacReqProtectedTimeOff();
        $period = new VacReqProtectedPeriod();

        $entity->addPeriod($period);
        $this->assertCount(1, $entity->getPeriods());
        $this->assertSame($entity, $period->getRequest());

        //adding the same period twice must not duplicate it
        $entity->addPeriod($period);
        $this->assertCount(1, $entity->getPeriods());

        $entity->removePeriod($period);
        $this->assertCount(0, $entity->getPeriods());
    }

    /**
     * getTotalHours must sum quantityHours across all periods.
     */
    public function testGetTotalHours() {
        $entity = new VacReqProtectedTimeOff();

        $p1 = $this->makePeriod("2024-03-01", "09:00", "2024-03-01", "17:00"); //8h
        $p1->recalculateQuantityHours();
        $p2 = $this->makePeriod("2024-03-02", "09:00", "2024-03-02", "13:30"); //4.5h
        $p2->recalculateQuantityHours();

        $entity->addPeriod($p1);
        $entity->addPeriod($p2);

        $this->assertEqualsWithDelta(12.5, $entity->getTotalHours(), 0.001);
    }

    /**
     * getFinalStartEndDates must return min period start and max period end.
     */
    public function testGetFinalStartEndDates() {
        $entity = new VacReqProtectedTimeOff();

        $entity->addPeriod($this->makePeriod("2024-03-05", "09:00", "2024-03-05", "17:00"));
        $entity->addPeriod($this->makePeriod("2024-03-01", "10:00", "2024-03-10", "12:00"));

        $res = $entity->getFinalStartEndDates();
        $this->assertEquals("2024-03-01 10:00", $res['startDate']->format('Y-m-d H:i'));
        $this->assertEquals("2024-03-10 12:00", $res['endDate']->format('Y-m-d H:i'));
    }

    /**
     * With no periods the final date range must be null/null.
     */
    public function testGetFinalStartEndDatesEmpty() {
        $entity = new VacReqProtectedTimeOff();
        $res = $entity->getFinalStartEndDates();
        $this->assertNull($res['startDate']);
        $this->assertNull($res['endDate']);
    }

    /**
     * getLeaveTypeName: 'unpaid' => "Unpaid Protected Time Off", anything else => "Paid...".
     */
    public function testGetLeaveTypeName() {
        $entity = new VacReqProtectedTimeOff();
        $entity->setLeaveType('unpaid');
        $this->assertSame("Unpaid Protected Time Off", $entity->getLeaveTypeName());

        $entity->setLeaveType('paid');
        $this->assertSame("Paid Protected Time Off", $entity->getLeaveTypeName());

        $entity->setLeaveType(null);
        $this->assertSame("Paid Protected Time Off", $entity->getLeaveTypeName());
    }

    /**
     * getRequestName prepends the capitalized leave type only when set.
     */
    public function testGetRequestName() {
        $entity = new VacReqProtectedTimeOff();
        $this->assertSame("Protected Time Off Request", $entity->getRequestName());

        $entity->setLeaveType('paid');
        $this->assertSame("Paid Protected Time Off Request", $entity->getRequestName());

        $entity->setLeaveType('unpaid');
        $this->assertSame("Unpaid Protected Time Off Request", $entity->getRequestName());
    }

    /**
     * getDetailedStatus concatenates request name and raw status.
     */
    public function testGetDetailedStatus() {
        $entity = new VacReqProtectedTimeOff();
        $entity->setLeaveType('paid');
        $this->assertSame("Paid Protected Time Off Request approved", $entity->getDetailedStatus());
    }

    /**
     * isOverallStatus compares against the request's single status field.
     */
    public function testIsOverallStatus() {
        $entity = new VacReqProtectedTimeOff();
        $this->assertTrue($entity->isOverallStatus('approved'));
        $this->assertFalse($entity->isOverallStatus('pending'));
    }

    /**
     * getRequestSubject appends "[Request ID #N]" to the detailed status.
     */
    public function testGetRequestSubject() {
        $entity = new VacReqProtectedTimeOff();
        $entity->setId(5);
        $entity->setLeaveType('paid');
        $this->assertSame(
            "Paid Protected Time Off Request approved [Request ID #5]",
            $entity->getRequestSubject()
        );
    }

    /**
     * getRequestMessageHeader: 'pending' maps to "set to Pending", other statuses are used raw.
     */
    public function testGetRequestMessageHeader() {
        $entity = new VacReqProtectedTimeOff();
        $entity->setLeaveType('paid');

        //default status approved
        $this->assertSame(
            "Paid Protected Time Off Request has been approved",
            $entity->getRequestMessageHeader()
        );

        $entity->setStatus('pending');
        $this->assertSame(
            "Paid Protected Time Off Request has been set to Pending",
            $entity->getRequestMessageHeader()
        );
    }

    /**
     * printRequestShort renders "<LeaveTypeName>: <total> h (<Status>)".
     */
    public function testPrintRequestShort() {
        $entity = new VacReqProtectedTimeOff();
        $entity->setLeaveType('paid');

        $period = $this->makePeriod("2024-03-01", "09:00", "2024-03-01", "17:00");
        $period->recalculateQuantityHours();
        $entity->addPeriod($period);

        $this->assertSame("Paid Protected Time Off: 8 h (Approved)", $entity->printRequestShort());
    }

    /**
     * getArrayFields must list the fields tracked by the event log diff.
     */
    public function testGetArrayFields() {
        $entity = new VacReqProtectedTimeOff();
        $fields = $entity->getArrayFields();
        $this->assertContains('leaveType', $fields);
        $this->assertContains('status', $fields);
        $this->assertContains('phone', $fields);
        $this->assertContains('institution', $fields);
        $this->assertContains('approverComment', $fields);
        $this->assertContains('comment', $fields);
    }

    /**
     * __toString must include the "### <RequestName> ###" header and the status line.
     */
    public function testRequestToString() {
        $entity = new VacReqProtectedTimeOff();
        $entity->setLeaveType('unpaid');
        $str = (string)$entity;
        $this->assertStringContainsString("### Unpaid Protected Time Off Request ###", $str);
        $this->assertStringContainsString("Status: Approved", $str);
        $this->assertStringContainsString("Leave Type: Unpaid Protected Time Off", $str);
    }

    /**
     * validateAndFinalizePeriods: a request whose periods are all completely empty
     * must return the "at least one valid time away period" error string.
     */
    public function testValidateAndFinalizePeriodsAllEmpty() {
        $controller = new ProtectedTimeOffController();

        $entity = new VacReqProtectedTimeOff();
        $entity->addPeriod(new VacReqProtectedPeriod());
        $entity->addPeriod(new VacReqProtectedPeriod());

        $res = $controller->validateAndFinalizePeriods($entity);

        $this->assertTrue(is_string($res));
        $this->assertSame("Please add at least one valid time away period.", $res);
        //empty subsections are dropped silently
        $this->assertCount(0, $entity->getPeriods());
    }

    /**
     * validateAndFinalizePeriods: one valid period among empty ones returns true,
     * drops the empties and recalculates quantityHours server side.
     */
    public function testValidateAndFinalizePeriodsOneValid() {
        $controller = new ProtectedTimeOffController();

        $entity = new VacReqProtectedTimeOff();
        $entity->addPeriod(new VacReqProtectedPeriod()); //empty -> dropped
        $valid = $this->makePeriod("2024-03-01", "09:00", "2024-03-01", "17:00");
        $entity->addPeriod($valid);

        $res = $controller->validateAndFinalizePeriods($entity);

        $this->assertTrue($res);
        $this->assertCount(1, $entity->getPeriods());
        $this->assertSame(8.0, $valid->getQuantityHours());
    }

    /**
     * validateAndFinalizePeriods: a period with data but end before start
     * must return the invalid-period error string.
     */
    public function testValidateAndFinalizePeriodsInvalid() {
        $controller = new ProtectedTimeOffController();

        $entity = new VacReqProtectedTimeOff();
        $entity->addPeriod($this->makePeriod("2024-03-02", "09:00", "2024-03-01", "17:00"));

        $res = $controller->validateAndFinalizePeriods($entity);

        $this->assertTrue(is_string($res));
        $this->assertStringContainsString("valid 'From' and 'To' date/time", $res);
    }

    /**
     * validateAndFinalizePeriods: a partially filled period (date but no valid range)
     * counts as "has data" and must fail validation rather than be dropped.
     */
    public function testValidateAndFinalizePeriodsPartialData() {
        $controller = new ProtectedTimeOffController();

        $entity = new VacReqProtectedTimeOff();
        $period = new VacReqProtectedPeriod();
        $period->setStartDate(new \DateTime("2024-03-01")); //only start date
        $entity->addPeriod($period);

        $res = $controller->validateAndFinalizePeriods($entity);

        $this->assertTrue(is_string($res));
        $this->assertStringContainsString("valid 'From' and 'To' date/time", $res);
    }
}
