<?php namespace Tests\Feature;

use Hampel\Seeder\Cli\Command\Run;
use Hampel\Seeder\CollectingRecorder;
use Hampel\Seeder\Context;
use Hampel\Seeder\Factory\ContentVoteFactory;
use Hampel\Seeder\Factory\ForumFactory;
use Hampel\Seeder\Factory\PostFactory;
use Hampel\Seeder\Factory\ThreadFactory;
use Hampel\Seeder\Factory\UserFactory;
use Hampel\Seeder\Record\Cleaner;
use Hampel\Seeder\Record\TableRecorder;
use Hampel\Seeder\Timeline;
use Hampel\Testing\Concerns\UsesDatabaseTransactions;
use Symfony\Component\Console\Tester\CommandTester;
use Tests\TestCase;

/**
 * Solutions to questions and votes on suggestions and answers, created for real inside a
 * transaction.
 */
class QuestionAndSuggestionTest extends TestCase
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
		$this->previous = Context::use(null);
	}

	protected function tearDown(): void
	{
		Context::use($this->previous);

		parent::tearDown();
	}

	public function test_a_solution_is_marked_on_its_question_and_counted_for_its_author_with_no_alert()
	{
		$this->recordInto('test-solution');
		$alerts = $this->rows('xf_user_alert');

		$question = ThreadFactory::new()->for(ForumFactory::new()->question()->create())->create();
		$answerer = UserFactory::new()->create();
		$answer = PostFactory::new()->for($question)->solution()->create(['user_id' => $answerer->user_id]);

		$this->assertDatabaseHas('xf_thread_question', [
			'thread_id' => $question->thread_id,
			'solution_post_id' => $answer->post_id,
			'solution_user_id' => $answerer->user_id,
		]);
		$thread = $this->app()->em()->find('XF:Thread', $question->thread_id);
		$this->assertSame($answer->post_id, $thread->type_data['solution_post_id']);
		$this->assertSame(1, (int) $this->app()->db()->fetchOne('SELECT question_solution_count FROM xf_user WHERE user_id = ?', $answerer->user_id));
		$this->assertSame($alerts, $this->rows('xf_user_alert'), 'nobody is told');
		$this->assertDatabaseCount('xf_moderator_log', 0, ['content_type' => 'thread', 'content_id' => $question->thread_id]);
	}

	public function test_a_second_solution_replaces_the_first_and_moves_the_count()
	{
		$this->recordInto('test-solution-again');

		$question = ThreadFactory::new()->for(ForumFactory::new()->question()->create())->create();
		[$first, $second] = UserFactory::new()->count(2)->create()->toArray();
		PostFactory::new()->for($question)->solution()->create(['user_id' => $first->user_id]);
		$replacement = PostFactory::new()->for($question)->solution()->create(['user_id' => $second->user_id]);

		$this->assertDatabaseHas('xf_thread_question', ['thread_id' => $question->thread_id, 'solution_post_id' => $replacement->post_id]);
		$this->assertSame(0, (int) $this->app()->db()->fetchOne('SELECT question_solution_count FROM xf_user WHERE user_id = ?', $first->user_id));
		$this->assertSame(1, (int) $this->app()->db()->fetchOne('SELECT question_solution_count FROM xf_user WHERE user_id = ?', $second->user_id));
	}

	public function test_a_solution_is_refused_outside_a_question_and_for_a_hidden_reply()
	{
		$this->recordInto('test-solution-refused');

		try
		{
			PostFactory::new()->for(ThreadFactory::new()->create())->solution()->create();
			$this->fail('a solution in a discussion thread was accepted');
		}
		catch (\InvalidArgumentException $e)
		{
			$this->assertStringContainsString('Only a reply in a question thread', $e->getMessage());
		}

		$question = ThreadFactory::new()->for(ForumFactory::new()->question()->create())->create();
		$this->expectExceptionMessage('A solution has to be a visible reply');
		PostFactory::new()->for($question)->moderated()->solution()->create();
	}

	public function test_votes_on_a_suggestion_come_from_the_recycled_members_and_add_up()
	{
		$this->recordInto('test-suggestion-votes');

		$author = UserFactory::new()->create();
		$voters = UserFactory::new()->count(3)->create();
		$suggestion = ThreadFactory::new()->for(ForumFactory::new()->suggestion()->create())->create(['user_id' => $author->user_id]);

		$votes = ContentVoteFactory::new()->for($suggestion)->recycle($voters)->recycle([$author])->count(3)->create();
		$down = ContentVoteFactory::new()->for($suggestion)->down()->create();

		$voterIds = array_map(function ($vote) { return $vote->vote_user_id; }, $votes->toArray());
		$this->assertNotContains($author->user_id, $voterIds, 'an author does not vote on their own');
		$this->assertCount(3, array_unique($voterIds));

		$thread = $this->app()->em()->find('XF:Thread', $suggestion->thread_id);
		$this->assertSame(2, $thread->vote_score);
		$this->assertSame(4, $thread->vote_count);
		$this->assertSame(0, (int) $this->app()->db()->fetchOne('SELECT vote_score FROM xf_user WHERE user_id = ?', $author->user_id), 'a suggestion does not count for its author');
		foreach ($votes AS $vote)
		{
			$this->assertGreaterThanOrEqual($suggestion->post_date, $vote->vote_date);
		}
		$this->assertSame(-1, $down->score);
		$this->assertSame(['content_type' => 'thread', 'content_id' => $suggestion->thread_id, 'vote_user_id' => $down->vote_user_id, 'score' => -1], ContentVoteFactory::describe($down));
	}

	public function test_a_vote_on_an_answer_counts_for_its_author()
	{
		$this->recordInto('test-answer-votes');

		$question = ThreadFactory::new()->for(ForumFactory::new()->question()->create())->create();
		$answer = PostFactory::new()->for($question)->create();
		ContentVoteFactory::new()->for($answer)->count(2)->create();

		$this->assertSame(2, $this->app()->em()->find('XF:Post', $answer->post_id)->vote_score);
		$this->assertSame(2, (int) $this->app()->db()->fetchOne('SELECT vote_score FROM xf_user WHERE user_id = ?', $answer->user_id));
	}

	public function test_a_vote_is_refused_where_xenforo_takes_none_and_twice_from_one_member()
	{
		$this->recordInto('test-votes-refused');

		try
		{
			ContentVoteFactory::new()->for(ThreadFactory::new()->create())->create();
			$this->fail('a vote on a discussion thread was accepted');
		}
		catch (\InvalidArgumentException $e)
		{
			$this->assertStringContainsString('only a suggestion, or a reply in a question thread', $e->getMessage());
		}

		$noDown = ForumFactory::new()->suggestion()->create(['type_config' => ['allow_downvote' => false, 'implemented_prefix_ids' => [], 'closed_prefix_ids' => []]]);
		try
		{
			ContentVoteFactory::new()->for(ThreadFactory::new()->for($noDown)->create())->down()->create();
			$this->fail('a downvote was accepted where the forum takes none');
		}
		catch (\InvalidArgumentException $e)
		{
			$this->assertStringContainsString('takes no downvotes', $e->getMessage());
		}

		$suggestion = ThreadFactory::new()->for(ForumFactory::new()->suggestion()->create())->create();
		$voter = UserFactory::new()->create();
		ContentVoteFactory::new()->for($suggestion)->create(['vote_user_id' => $voter->user_id]);

		$this->expectExceptionMessage('has voted on thread');
		ContentVoteFactory::new()->for($suggestion)->create(['vote_user_id' => $voter->user_id]);
	}

	public function test_cleaning_leaves_no_vote_or_solution_and_puts_the_counts_back()
	{
		$tables = ['xf_thread', 'xf_post', 'xf_thread_question', 'xf_content_vote', 'xf_user', 'xf_node', 'xf_moderator_log', 'xf_user_alert'];
		$before = $this->counts($tables);
		$this->recordInto('test-vote-clean');

		// an existing member, so their counts have to be put back rather than deleted with them
		$existing = UserFactory::new()->create();
		$this->app()->db()->update('xf_user', ['vote_score' => 0, 'question_solution_count' => 0], 'user_id = ?', $existing->user_id);
		$this->recordInto('test-vote-clean-2');

		$question = ThreadFactory::new()->for(ForumFactory::new()->question()->create())->create();
		$answer = PostFactory::new()->for($question)->solution()->create(['user_id' => $existing->user_id]);
		ContentVoteFactory::new()->for($answer)->count(2)->create();
		$suggestion = ThreadFactory::new()->for(ForumFactory::new()->suggestion()->create())->create();
		ContentVoteFactory::new()->for($suggestion)->count(2)->create();

		$this->assertSame(1, (int) $this->app()->db()->fetchOne('SELECT question_solution_count FROM xf_user WHERE user_id = ?', $existing->user_id));
		$this->assertSame(2, (int) $this->app()->db()->fetchOne('SELECT vote_score FROM xf_user WHERE user_id = ?', $existing->user_id));

		$result = (new Cleaner())->clean('test-vote-clean-2');

		$this->assertSame([], $result['failed']);
		$this->assertSame([0, 0], array_map('intval', array_values($this->app()->db()->fetchRow(
			'SELECT question_solution_count, vote_score FROM xf_user WHERE user_id = ?', $existing->user_id
		))));

		$this->assertSame([], (new Cleaner())->clean('test-vote-clean')['failed']);
		$this->assertSame($before, $this->counts($tables));
	}

	public function test_the_thread_seeder_solves_questions_and_votes_on_suggestions_when_asked()
	{
		[$code, $json, $summary] = $this->run_([
			'seeder' => 'Thread', '--batch' => 'test-solved', '--seed' => '7',
			'--param' => ['threads=3', 'replies=1', 'authors=3', 'prefix=0', 'forum_type=question', 'solved=2'],
		]);
		$this->assertSame(0, $code, $summary);
		$created = json_decode($json, true)['created'];
		$threadIds = array_column($created['XF:Thread'], 'id');
		$this->assertSame(2, (int) $this->app()->db()->fetchOne(
			'SELECT COUNT(*) FROM xf_thread_question WHERE solution_post_id > 0 AND thread_id IN (' . implode(',', array_map('intval', $threadIds)) . ')'
		));

		[$code, $json, $summary] = $this->run_([
			'seeder' => 'Thread', '--batch' => 'test-votes', '--seed' => '7',
			'--param' => ['threads=4', 'replies=0', 'authors=3', 'prefix=0', 'forum_type=suggestion', 'votes=2'],
		]);
		$this->assertSame(0, $code, $summary);
		$created = json_decode($json, true)['created'];
		$votes = $created['XF:ContentVote'] ?? [];
		$this->assertNotEmpty($votes, 'with a fixed seed some suggestions get votes');
		foreach (array_count_values(array_column($votes, 'content_id')) AS $count)
		{
			$this->assertLessThanOrEqual(2, $count);
		}
		$this->assertSame([], array_diff(array_column($votes, 'vote_user_id'), array_column($created['XF:User'], 'id')), 'only the authors vote');
	}

	private function run_(array $input): array
	{
		$tester = new CommandTester(new Run());
		$code = $tester->execute($input, ['decorated' => false, 'capture_stderr_separately' => true]);

		return [$code, $tester->getDisplay(), $tester->getErrorOutput()];
	}

	private function recordInto(string $batch): CollectingRecorder
	{
		$recorder = new CollectingRecorder(new TableRecorder($batch));
		Context::use(new Context(Context::faker('en_US', 1), $recorder, Timeline::span('90d'), 'password'));

		return $recorder;
	}

	private function rows(string $table): int
	{
		return (int) $this->app()->db()->fetchOne("SELECT COUNT(*) FROM {$table}");
	}

	private function counts(array $tables): array
	{
		$counts = [];
		foreach ($tables AS $table)
		{
			$counts[$table] = $this->rows($table);
		}

		return $counts;
	}
}
