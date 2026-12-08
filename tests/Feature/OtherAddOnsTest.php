<?php namespace Tests\Feature;

use Hampel\Seeder\Cli\Command\Run;
use Hampel\Seeder\CollectingRecorder;
use Hampel\Seeder\Context;
use Hampel\Seeder\Factory\AlbumFactory;
use Hampel\Seeder\Factory\MediaCategoryFactory;
use Hampel\Seeder\Factory\MediaFactory;
use Hampel\Seeder\Factory\PreRegRatingFactory;
use Hampel\Seeder\Factory\ResourceCategoryFactory;
use Hampel\Seeder\Factory\ResourceFactory;
use Hampel\Seeder\Factory\ResourceRatingFactory;
use Hampel\Seeder\NullRecorder;
use Hampel\Seeder\Seed\SampleSeeder;
use Hampel\Seeder\Timeline;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Console\Tester\CommandTester;
use Tests\TestCase;

/**
 * Resource Manager and Media Gallery content, on a forum that has neither.
 *
 * **That they create and remove content correctly is not tested here.** This suite loads this
 * add-on alone, and those add-ons' entities need their own class extensions and listeners to be
 * loaded. seeder:validate on a forum that has them is the proof: see TESTING.md.
 */
class OtherAddOnsTest extends TestCase
{
	/** @var Context|null */
	private $previous;

	protected function setUp(): void
	{
		parent::setUp();

		$this->setConfig('hampelSeeder', ['enabled' => true]);
		$this->withActiveAddOns();
		$this->previous = Context::use(new Context(Context::faker('en_US', 1), new NullRecorder(), Timeline::span('90d'), 'password'));
	}

	protected function tearDown(): void
	{
		Context::use($this->previous);

		parent::tearDown();
	}

	#[DataProvider('factories')]
	public function test_a_factory_for_an_add_on_the_forum_lacks_says_so(string $factory, string $addOn)
	{
		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage("need the {$addOn} add-on, which is not installed and active on this forum");

		// attributes given, so that nothing has to be created before the factory is asked
		$factory::new()->make(['user_id' => 1, 'resource_category_id' => 1, 'category_id' => 1, 'album_id' => 0, 'resource_id' => 1, 'content_id' => 1]);
	}

	public static function factories(): array
	{
		return [
			'resource category' => [ResourceCategoryFactory::class, 'XFRM'],
			'resource' => [ResourceFactory::class, 'XFRM'],
			'resource rating' => [ResourceRatingFactory::class, 'XFRM'],
			'rating before registering' => [PreRegRatingFactory::class, 'XFRM'],
			'media category' => [MediaCategoryFactory::class, 'XFMG'],
			'album' => [AlbumFactory::class, 'XFMG'],
			'media item' => [MediaFactory::class, 'XFMG'],
		];
	}

	public function test_a_comment_on_an_album_is_refused_anything_but_an_album()
	{
		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage('onAlbum() takes an album, not XF:User');

		\Hampel\Seeder\Factory\MediaCommentFactory::new()->onAlbum($this->app()->find('XF:User', 1));
	}

	public static function categoryFactories(): array
	{
		return ['media' => [MediaCategoryFactory::class, 'XFMG:Category'], 'resource' => [ResourceCategoryFactory::class, 'XFRM:Category']];
	}

	#[DataProvider('categoryFactories')]
	public function test_a_category_goes_only_inside_a_saved_category_of_its_own_kind(string $factory, string $shortName)
	{
		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage("A category goes inside a saved {$shortName} category");

		$factory::new()->in($this->app()->find('XF:User', 1));
	}

	#[DataProvider('categoryFactories')]
	public function test_category_permissions_go_only_to_a_saved_user_group(string $factory, string $shortName)
	{
		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage('Category permissions are given to a saved user group');

		$factory::new()->permitting(999999999, ['xfmg' => ['view' => 'deny']]);
	}

	public function test_a_comment_on_an_album_needs_the_gallery_too()
	{
		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('need the XFMG add-on, which is not installed and active on this forum');

		\Hampel\Seeder\Factory\MediaCommentFactory::new()->onAlbum()->make(['user_id' => 1, 'content_id' => 1]);
	}

	#[DataProvider('seeders')]
	public function test_a_seeder_for_an_add_on_the_forum_lacks_refuses_before_creating_anything(string $seeder, string $addOn)
	{
		$this->fakesErrors();
		$users = (int) $this->app()->db()->fetchOne('SELECT COUNT(*) FROM xf_user');

		$tester = new CommandTester(new Run());
		$code = $tester->execute(['seeder' => $seeder, '--batch' => 'test-other-' . strtolower($seeder)], ['capture_stderr_separately' => true]);

		$this->assertSame(1, $code);
		$this->assertStringContainsString("({$addOn}), which is not installed and active on this forum", $tester->getErrorOutput());
		$this->assertSame($users, (int) $this->app()->db()->fetchOne('SELECT COUNT(*) FROM xf_user'));
		$this->assertNoErrorsLogged(); // a refusal is not a server error
		$this->assertDatabaseCount('xf_hampel_seeder_record', 0, ['batch' => 'test-other-' . strtolower($seeder)]);
	}

	public static function seeders(): array
	{
		return ['resources' => ['Resource', 'XFRM'], 'media' => ['Media', 'XFMG'], 'media tree' => ['MediaTree', 'XFMG']];
	}

	public function test_the_sample_leaves_both_out_on_a_forum_without_them()
	{
		// This test is not in a transaction and its stand-in runs no seeder, so the sample must
		// make nothing itself: anything it did make here would be left on the forum, unrecorded.
		$db = $this->app()->db();
		// a forum without Resource Manager or Media Gallery has no tables of theirs to count
		$tables = array_values(array_filter(
			['xf_user', 'xf_node', 'xf_rm_category', 'xf_mg_category', 'xf_user_group'],
			fn ($table) => (bool) $db->fetchOne('SHOW TABLES LIKE ' . $db->quote($table))
		));
		$before = array_map(fn ($table) => (int) $db->fetchOne("SELECT COUNT(*) FROM {$table}"), $tables);

		$sample = new class([]) extends SampleSeeder
		{
			public $called = [];

			public function call($seeders, array $params = []): void
			{
				$this->called[] = $seeders;
			}
		};
		$sample->run();

		$this->assertNotContains(\Hampel\Seeder\Seed\ResourceSeeder::class, $sample->called);
		$this->assertNotContains(\Hampel\Seeder\Seed\MediaSeeder::class, $sample->called);
		$this->assertContains(\Hampel\Seeder\Seed\ThreadSeeder::class, $sample->called);

		$this->withActiveAddOns(['XFRM', 'XFMG']);
		$sample->called = [];
		$sample->run();

		$this->assertContains(\Hampel\Seeder\Seed\ResourceSeeder::class, $sample->called);
		$this->assertContains(\Hampel\Seeder\Seed\MediaSeeder::class, $sample->called);
		$this->assertContains(\Hampel\Seeder\Seed\MediaTreeSeeder::class, $sample->called);

		$this->assertSame($before, array_map(fn ($table) => (int) $db->fetchOne("SELECT COUNT(*) FROM {$table}"), $tables), 'the sample made something itself');
	}
}
