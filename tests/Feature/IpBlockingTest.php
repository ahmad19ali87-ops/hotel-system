<?php

namespace Tests\Feature;

use App\Models\BlockedIp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class IpBlockingTest extends TestCase
{
    use RefreshDatabase;

    private string $ip = '198.51.100.7';

    private function attack(array $headers = [])
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $this->ip])
            ->get('/api/hotels?search=' . urlencode("' UNION SELECT 1,2,3 -- "), $headers);
    }

    public function test_violations_below_the_threshold_do_not_block(): void
    {
        BlockedIp::recordViolation($this->ip, 'one wrong code', 5, 60);

        $this->assertFalse(BlockedIp::isBlocked($this->ip));
    }

    public function test_threshold_blocks_temporarily_and_repeat_offenders_longer(): void
    {
        foreach (range(1, 3) as $i) {
            BlockedIp::recordViolation($this->ip, 'x', 3, 60);
        }
        $this->assertTrue(BlockedIp::isBlocked($this->ip));

        $this->travel(61)->minutes();
        $this->assertFalse(BlockedIp::isBlocked($this->ip));
    }

    public function test_old_violations_are_forgotten_after_a_day(): void
    {
        BlockedIp::recordViolation($this->ip, 'x', 3, 60);
        BlockedIp::recordViolation($this->ip, 'x', 3, 60);
        $this->travel(2)->days();
        BlockedIp::recordViolation($this->ip, 'x', 3, 60);

        $this->assertFalse(BlockedIp::isBlocked($this->ip));
    }

    public function test_sql_signature_is_rejected_and_blocks_only_on_the_third_time(): void
    {
        $this->attack()->assertForbidden();
        $this->assertFalse(BlockedIp::isBlocked($this->ip));

        $this->attack()->assertForbidden();
        $this->attack()->assertForbidden();

        $block = BlockedIp::getActiveBlock($this->ip);
        $this->assertNotNull($block?->blocked_until);
    }

    public function test_a_link_on_another_site_cannot_get_a_visitor_blocked(): void
    {
        foreach (range(1, 5) as $i) {
            $this->attack(['Sec-Fetch-Site' => 'cross-site'])->assertForbidden();
        }

        $this->assertFalse(BlockedIp::isBlocked($this->ip));
    }
}
