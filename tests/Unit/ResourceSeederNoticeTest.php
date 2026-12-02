<?php namespace Tests\Unit;

use Hampel\Seeder\Seed\ResourceSeeder;
use Tests\TestCase;

/**
 * The Resource seeder warns when ratings held before registering can never be completed.
 */
class ResourceSeederNoticeTest extends TestCase
{
	public function test_guests_with_pre_registration_actions_off_says_approving_makes_nothing()
	{
		$this->setOption('preRegAction', ['enabled' => false, 'userGroups' => [2], 'permissionCombinationId' => false]);

		$notices = (new ResourceSeeder(['guests' => 2]))->notices();

		$this->assertCount(1, $notices);
		$this->assertStringContainsString('preRegAction', $notices[0]);
		$this->assertStringContainsString('approving a member deletes their rating', $notices[0]);
	}

	public function test_nothing_is_said_with_the_option_on_or_without_guests()
	{
		$this->setOption('preRegAction', ['enabled' => true, 'userGroups' => [2], 'permissionCombinationId' => false]);
		$this->assertSame([], (new ResourceSeeder(['guests' => 2]))->notices());

		$this->setOption('preRegAction', ['enabled' => false, 'userGroups' => [2], 'permissionCombinationId' => false]);
		$this->assertSame([], (new ResourceSeeder())->notices());
		$this->assertSame([], (new ResourceSeeder(['guests' => 0]))->notices());
	}
}
