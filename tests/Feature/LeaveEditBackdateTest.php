<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * How far back HR/managers may move a leave's start date when editing it
 * (LEAVE_EDIT_BACKDATE_MONTHS). Needs the database seeded by
 * tests/backup-e2e (dmt = HR, emp3 = employee 3).
 * Only the start_date rule is asserted; other fields may still fail.
 */
class LeaveEditBackdateTest extends TestCase
{
    use DatabaseTransactions;

    private function hr(): User
    {
        return User::where('username', 'dmt')->firstOrFail();
    }

    private function payload(string $start): array
    {
        return [
            'employee_id'   => 3,
            'start_date'    => $start,
            'end_date'      => $start,
            'days'          => 1,
            'leave_type_id' => 1,
            'leave_time'    => 'full',
            'reason'        => 'test',
        ];
    }

    private function edit(string $start)
    {
        return $this->actingAs($this->hr())
            ->from('/leave-request/approve')
            ->put('/leave-request/subordinate-leave/999999', $this->payload($start));
    }

    private function monthsAgo(int $months, int $plusDays = 0): string
    {
        return date('Y-m-d', strtotime("-{$months} months {$plusDays} days"));
    }

    public function test_default_is_one_month(): void
    {
        $this->assertSame(1, config('leave.edit_backdate_months'));
        $this->edit($this->monthsAgo(1))->assertSessionDoesntHaveErrors('start_date');
        $this->edit($this->monthsAgo(1, -1))->assertSessionHasErrors('start_date');
    }

    public function test_edit_allows_the_configured_months_back(): void
    {
        config(['leave.edit_backdate_months' => 3]);

        $this->edit($this->monthsAgo(3))->assertSessionDoesntHaveErrors('start_date');
        $this->edit($this->monthsAgo(2))->assertSessionDoesntHaveErrors('start_date');
        $this->edit($this->monthsAgo(3, -1))->assertSessionHasErrors('start_date');
    }

    public function test_zero_means_today_onward(): void
    {
        config(['leave.edit_backdate_months' => 0]);

        $this->edit(date('Y-m-d'))->assertSessionDoesntHaveErrors('start_date');
        $this->edit(date('Y-m-d', strtotime('-1 day')))->assertSessionHasErrors('start_date');
    }

    public function test_creating_subordinate_leave_still_blocks_past_dates(): void
    {
        config(['leave.edit_backdate_months' => 12]);

        $this->actingAs($this->hr())
            ->from('/leave-request/create/subordinate-leave')
            ->post('/leave-request/subordinate-leave', $this->payload(date('Y-m-d', strtotime('-1 day'))))
            ->assertSessionHasErrors('start_date');
    }

    /** @dataProvider envValues */
    public function test_env_value_is_parsed(?string $env, int $expected): void
    {
        $env === null ? putenv('LEAVE_EDIT_BACKDATE_MONTHS') : putenv("LEAVE_EDIT_BACKDATE_MONTHS={$env}");
        unset($_ENV['LEAVE_EDIT_BACKDATE_MONTHS'], $_SERVER['LEAVE_EDIT_BACKDATE_MONTHS']);
        try {
            $config = require base_path('config/leave.php');
            $this->assertSame($expected, $config['edit_backdate_months']);
        } finally {
            putenv('LEAVE_EDIT_BACKDATE_MONTHS');
        }
    }

    public function envValues(): array
    {
        return [
            'unset'    => [null, 1],
            'six'      => ['6', 6],
            'zero'     => ['0', 0],
            'negative' => ['-2', 0],
            'garbage'  => ['abc', 0],
        ];
    }
}
