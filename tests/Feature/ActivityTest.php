<?php namespace Tests\Feature;

use Hampel\Seeder\Cli\Command\Run;
use Hampel\Seeder\CollectingRecorder;
use Hampel\Seeder\Context;
use Hampel\Seeder\Factory\PostFactory;
use Hampel\Seeder\Factory\ReactionFactory;
use Hampel\Seeder\Factory\ThreadFactory;
use Hampel\Seeder\Factory\UserFactory;
use Hampel\Seeder\Record\Cleaner;
use Hampel\Seeder\Record\TableRecorder;
use Hampel\Seeder\Timeline;
use Hampel\Testing\Concerns\UsesDatabaseTransactions;
use Symfony\Component\Console\Tester\CommandTester;
use Tests\TestCase;
use XF\Repository\TrendingContentRepository;

/**
 * XenForo's content activity log, which says what is trending: the views a factory adds to it, and
 * the days seeded replies and reactions are logged on. Threads only - media items and resources
 * belong to add-ons the suite does not load.
 */
class ActivityTest extends TestCase
{
	use UsesDatabaseTransactions;

	/** @var Context|null */
	private $previous;

	protected function setUp(): void
	{
		parent::setUp();

		$this->setConfig('hampelSeeder', ['enabled' => true]);
		$this->useTemporaryCodeCache();
		$this->fakesMail();
		$this->fakesJobs();
		$this->setOption('activityLogLength', 30);
		$this->previous = Context::use(null);
	}

	protected function tearDown(): void
	{
		Context::use($this->previous);

		parent::tearDown();
	}

	public function test_views_on_a_day_are_in_the_threads_count_and_in_the_log_on_that_day()
	{
		$this->recordInto('test-views-day');

		$thread = ThreadFactory::new()->viewed(1000, time() - 5 * 86400)->create(['post_date' => time() - 60 * 86400]);

		$this->assertDatabaseHas('xf_thread', ['thread_id' => $thread->thread_id, 'view_count' => 1000]);
		$this->assertSame([5 => 1000], $this->logged($thread->thread_id, 'view_count'));
		$this->assertDatabaseHas('xf_content_activity_log', [
			'content_type' => 'thread', 'content_id' => $thread->thread_id,
			'content_date' => $thread->post_date, 'content_container_id' => $thread->node_id,
		]);
		$this->assertSame(1000, ThreadFactory::describe($thread)['view_count']);
	}

	public function test_views_with_no_day_are_spread_from_the_threads_date_to_today_and_add_up()
	{
		$this->recordInto('test-views-spread');

		$thread = ThreadFactory::new()->viewed(1001)->create(['post_date' => time() - 9 * 86400]);

		$logged = $this->logged($thread->thread_id, 'view_count');
		$this->assertSame(1001, array_sum($logged));
		$this->assertEqualsCanonicalizing(range(0, 9), array_keys($logged));
		$this->assertGreaterThan(10, max($logged) - min($logged), 'some days are busier than others');
		$this->assertDatabaseHas('xf_thread', ['thread_id' => $thread->thread_id, 'view_count' => 1001]);
	}

	public function test_views_older_than_the_log_keeps_are_only_in_the_count()
	{
		$this->recordInto('test-views-old');

		$spread = ThreadFactory::new()->viewed(6000)->create(['post_date' => time() - 59 * 86400]);
		$old = ThreadFactory::new()->viewed(10, time() - 40 * 86400)->create(['post_date' => time() - 59 * 86400]);

		$logged = $this->logged($spread->thread_id, 'view_count');
		$this->assertLessThanOrEqual(30, max(array_keys($logged)));
		$this->assertLessThan(6000, array_sum($logged));
		$this->assertSame(6000, $spread->view_count);
		$this->assertSame([], $this->logged($old->thread_id, 'view_count'));
		$this->assertSame(10, $old->view_count);
	}

	public function test_a_thread_is_not_viewed_unless_asked_and_replies_leave_its_views_alone()
	{
		$this->recordInto('test-views-none');

		$plain = ThreadFactory::new()->create();
		$this->assertSame(0, $plain->view_count);
		$this->assertSame([], $this->logged($plain->thread_id, 'view_count'));
		$this->assertArrayNotHasKey('view_count', ThreadFactory::describe($plain));

		$viewed = ThreadFactory::new()->viewed(7, time())->has(PostFactory::new()->count(2))->create();
		$this->assertDatabaseHas('xf_thread', ['thread_id' => $viewed->thread_id, 'view_count' => 7, 'reply_count' => 2]);
	}

	public function test_views_it_cannot_have_had_are_refused_before_anything_is_saved()
	{
		$this->recordInto('test-views-refused');
		$attributes = ['post_date' => time() - 10 * 86400, 'node_id' => ThreadFactory::new()->create()->node_id,
			'user_id' => UserFactory::new()->create()->user_id];
		$threads = $this->rows('xf_thread');

		foreach ([[-1, null], [5, time() - 12 * 86400], [5, time() + 86400]] AS [$views, $date])
		{
			try
			{
				ThreadFactory::new()->viewed($views, $date)->create($attributes);
				$this->fail("{$views} views on " . ($date ? gmdate('Y-m-d', $date) : 'no day') . ' were accepted');
			}
			catch (\InvalidArgumentException $e)
			{
				$this->assertStringContainsString('cannot have been viewed', $e->getMessage());
			}
		}
		$this->assertSame($threads, $this->rows('xf_thread'));
	}

	public function test_replies_and_reactions_are_logged_on_their_own_days_and_not_today()
	{
		$this->recordInto('test-activity-dates');
		$thread = ThreadFactory::new()->create(['post_date' => time() - 25 * 86400]);
		foreach ([20, 5, 5] AS $ago)
		{
			PostFactory::new()->for($thread)->create(['post_date' => time() - $ago * 86400]);
		}
		$reactor = UserFactory::new()->create(['register_date' => time() - 40 * 86400]);
		ReactionFactory::new()->for($thread)->recycle($reactor)->reaction(1)->create(['reaction_date' => time() - 12 * 86400]);

		$this->assertSame([20 => 1, 5 => 2], $this->logged($thread->thread_id, 'reply_count'));
		$this->assertSame([12 => 1], $this->logged($thread->thread_id, 'reaction_count'));
	}

	public function test_what_is_trending_follows_the_days_the_views_were_on()
	{
		$this->setOption('trendingContentWeights', ['view_count' => 1]);
		$this->setOption('trendingContentHalfLife', 2);
		$this->recordInto('test-trending');

		$nodeId = ThreadFactory::new()->create()->node_id;
		$factory = ThreadFactory::new()->state(['node_id' => $nodeId, 'post_date' => time() - 28 * 86400]);
		$old = $factory->viewed(3000, time() - 20 * 86400)->create()->thread_id;
		$week = $factory->viewed(2000, time() - 5 * 86400)->create()->thread_id;
		$new = $factory->viewed(1000, time())->create()->thread_id;

		$this->assertSame([$old, $week, $new], $this->trending('top', 30, $nodeId));
		$this->assertSame([$week, $new], $this->trending('top', 7, $nodeId));
		$this->assertSame([$new, $week, $old], $this->trending('hot', 30, $nodeId));
	}

	public function test_the_thread_seeder_gives_each_thread_fewer_views_than_the_last_and_cleaning_takes_the_log_too()
	{
		$before = $this->rows('xf_content_activity_log');

		[$code, , $summary] = $this->run_([
			'seeder' => 'Thread', '--batch' => 'test-views-seeder', '--seed' => '7', '--span' => '20d',
			'--param' => ['threads=4', 'replies=0', 'authors=2', 'prefix=0', 'views=1200'],
		]);

		$this->assertSame(0, $code, $summary);
		$this->assertSame([1200, 600, 400, 300], array_map('intval', $this->app()->db()->fetchAllColumn(
			"SELECT t.view_count FROM xf_thread t JOIN xf_hampel_seeder_record r ON r.entity = 'XF:Thread' AND r.entity_id = t.thread_id
				WHERE r.batch = 'test-views-seeder' ORDER BY t.thread_id"
		)));
		$this->assertGreaterThan($before, $this->rows('xf_content_activity_log'));

		$this->assertSame([], (new Cleaner())->clean('test-views-seeder')['failed']);
		$this->assertSame($before, $this->rows('xf_content_activity_log'));
	}

	/**
	 * @return int[] the ids of a forum's threads, most trending first
	 */
	private function trending(string $order, int $duration, int $nodeId): array
	{
		$result = $this->app()->repository(TrendingContentRepository::class)->createResult($order, $duration, 'thread', $nodeId);

		return array_map('intval', array_column($result->content_data, 'content_id'));
	}

	/**
	 * @return array<int, int> how many days ago => the metric, oldest first, days of none left out
	 */
	private function logged(int $threadId, string $metric): array
	{
		return array_map('intval', $this->app()->db()->fetchPairs(
			"SELECT DATEDIFF(UTC_DATE(), log_date), {$metric} FROM xf_content_activity_log
				WHERE content_type = 'thread' AND content_id = ? AND {$metric} <> 0 ORDER BY log_date", $threadId
		));
	}

	private function rows(string $table): int
	{
		return (int) $this->app()->db()->fetchOne("SELECT COUNT(*) FROM {$table}");
	}

	private function recordInto(string $batch): CollectingRecorder
	{
		$recorder = new CollectingRecorder(new TableRecorder($batch));
		Context::use(new Context(Context::faker('en_US', 1), $recorder, Timeline::span('90d'), 'password'));

		return $recorder;
	}

	private function run_(array $input): array
	{
		$tester = new CommandTester(new Run());
		$code = $tester->execute($input, ['decorated' => false, 'capture_stderr_separately' => true]);

		return [$code, $tester->getDisplay(), $tester->getErrorOutput()];
	}
}
