<?php namespace Hampel\Seeder\Seed;

use Hampel\Seeder\Factory\MediaCategoryFactory;
use Hampel\Seeder\Factory\MediaFactory;
use Hampel\Seeder\Factory\UserFactory;
use Hampel\Seeder\Factory\UserGroupFactory;
use XF\Entity\User;
use XF\Mvc\Entity\Entity;

/**
 * A XenForo Media Gallery category tree three levels deep, as large as asked, with category
 * permissions that put visitors in different permission combinations. Media Gallery has to be
 * installed.
 *
 * Parameters:
 *
 *     top          how many top-level categories (3)
 *     parents      how many categories under them, spread evenly (6)
 *     leaves       how many categories holding media items under the parents, spread at random (24)
 *     wide         how many leaves under one more parent of its own, for a category with very many
 *                  children (0)
 *     parent_type  what the top-level categories and parents are: container, which holds only
 *                  categories; media, a category for media items that holds none, as a gallery
 *                  upgraded from XenForo 1 has them; or mixed, the two in turn (container)
 *     stocked      how many leaves get media items (3)
 *     media        how many items each of those gets (2)
 *     authors      how many members to create as the items' authors (3)
 *     denied       how many parents a new user group may not view, with everything in them (1)
 *     upload_only  how many leaves only a new user group may add media to (1)
 *     guests       1 for the last top-level category, with everything in it, to be hidden from
 *                  guests (1)
 *     members      how many new members in each new user group (2)
 *
 * Titles are places, many sharing a word - "Zoo", "Park", "Safari" - and one leaf in forty given
 * the title of an earlier one, so some are the same under different parents. Some are in letters MySQL's general collation does not fold to plain Latin
 * (ø, æ, œ, ł, đ, ð, þ, ß), some have accents it does fold, and some are Cyrillic or Greek, for
 * testing a search on title.
 *
 * The permissions are set as the control panel sets them and go with their categories: `view`
 * denied to the group on each denied parent, `add` reset for registered members and allowed to the
 * other group on each upload-only leaf, and `view` reset for guests on the hidden category. A new
 * user group marks every style as changed when it is made and when it is removed - see
 * `UserGroupFactory`.
 *
 * Nobody is alerted or mailed.
 */
class MediaTreeSeeder extends AbstractSeeder
{
	private const PLACES = [
		'Adelaide', 'Ballarat', 'Bendigo', 'Cairns', 'Darwin', 'Dubbo', 'Geelong', 'Hobart', 'Mildura', 'Orange',
		'Perth', 'Toowoomba', 'Wagga Wagga', 'Werribee', 'Halls Gap', 'Monarto', 'Healesville', 'Taronga',
		'Auckland', 'Wellington', 'Chester', 'Edinburgh', 'Bristol', 'Dublin', 'Antwerp', 'Rotterdam', 'Leipzig',
		'Prague', 'Vienna', 'Madrid', 'Lisbon', 'Singapore', 'San Diego', 'Toronto', 'Calgary', 'Cincinnati',
	];

	/** places in letters general_ci leaves alone, and places with accents it folds */
	private const UNFOLDED = [
		'København', 'Łódź', 'Æbeltoft', 'Staßfurt', 'Þingvellir', 'Ålesund', 'Bjørnø', 'Đakovo',
		'Hveragerði', 'Œuilly', 'Wrocław', 'Kristiansand Dyrepark Ørnereiret',
	];
	private const ACCENTED = ['Zürich', 'Málaga', 'Córdoba', 'Besançon', 'Nîmes', 'São Paulo', 'Göteborg', 'Münster'];
	private const OTHER_SCRIPTS = [
		'Московский зоопарк', 'Новосибирский зоопарк', 'Ленинградский зоопарк', 'Αττικό Ζωολογικό Πάρκο',
		'Ζωολογικός κήπος Θεσσαλονίκης', 'Πάρκο Τρίτση',
	];

	private const KINDS = ['Zoo', 'Park', 'Safari', 'Wildlife Park', 'Aquarium', 'Sanctuary', 'Tiergarten', 'Reserve', 'Open Range Zoo', 'Botanic Gardens'];
	private const REGIONS = ['Oceania', 'Europe', 'Asia', 'Africa', 'North America', 'South America', 'Antarctica'];

	/** @var string[] leaf titles given so far, for the few given twice */
	private $given = [];

	/** @var bool[] the same, as keys */
	private $taken = [];

	public function run()
	{
		if (!\XF::isAddOnActive('XFMG'))
		{
			throw new \InvalidArgumentException('The MediaTree seeder needs XenForo Media Gallery (XFMG), which is not installed and active on this forum');
		}

		$parentType = (string) $this->param('parent_type', 'container');
		if (!in_array($parentType, ['container', 'media', 'mixed'], true))
		{
			throw new \InvalidArgumentException("parent_type is container, media or mixed, not '{$parentType}'");
		}

		$top = max(1, $this->count('top', 3));
		$parents = max(1, $this->count('parents', 6));
		$denied = min($parents, $this->count('denied', 1));
		$uploadOnly = $this->count('upload_only', 1);
		$members = $this->count('members', 2);

		$viewers = $denied ? $this->group('Restricted viewers', $members) : null;
		$uploaders = $uploadOnly ? $this->group('Gallery uploaders', $members) : null;

		$typed = function (MediaCategoryFactory $factory, int $i) use ($parentType)
		{
			return $parentType === 'container' || ($parentType === 'mixed' && $i % 2 === 0) ? $factory->container() : $factory;
		};

		$tops = [];
		for ($i = 0; $i < $top; $i++)
		{
			$category = $typed(MediaCategoryFactory::new(), $i);
			if ($i === $top - 1 && $this->count('guests', 1))
			{
				$category = $category->permitting(User::GROUP_GUEST, ['xfmg' => ['view' => 'reset']]);
			}
			$tops[] = $category->create(['title' => $this->numbered(self::REGIONS, $i), 'display_order' => ($i + 1) * 10]);
		}

		$under = [];
		for ($i = 0; $i < $parents; $i++)
		{
			$category = $typed(MediaCategoryFactory::new()->in($tops[$i % $top]), $i);
			if ($i < $denied)
			{
				$category = $category->permitting($viewers, ['xfmg' => ['view' => 'deny']]);
			}
			$under[] = $category->create(['title' => $this->faker()->country()]);
		}

		$leaves = [];
		for ($n = 0, $count = $this->count('leaves', 24); $n < $count; $n++)
		{
			$leaves[] = $this->leaf($under[mt_rand(0, $parents - 1)], $n < $uploadOnly ? $uploaders : null);
		}

		$wide = $this->count('wide', 0);
		if ($wide)
		{
			$parent = $typed(MediaCategoryFactory::new()->in($tops[0]), 0)->create(['title' => $this->faker()->country()]);
			for ($n = 0; $n < $wide; $n++)
			{
				$leaves[] = $this->leaf($parent, null);
			}
		}

		$stocked = min(count($leaves), $this->count('stocked', 3));
		$perLeaf = $this->count('media', 2);
		if ($stocked && $perLeaf)
		{
			$media = MediaFactory::new()->recycle(UserFactory::new()->count(max(1, $this->count('authors', 3)))->create());
			foreach (array_slice($leaves, 0, $stocked) AS $leaf)
			{
				$media->recycle($leaf)->count($perLeaf)->create();
			}
		}
	}

	public function notices(): array
	{
		return $this->count('guests', 1) && $this->count('top', 3) <= 1
			? ['guests: with one top-level category, the whole tree is hidden from guests']
			: [];
	}

	private function group(string $title, int $members): Entity
	{
		$group = UserGroupFactory::new()->create(['title' => $title]);
		UserFactory::new()->count($members)->create(['secondary_group_ids' => [$group->user_group_id]]);

		return $group;
	}

	private function leaf(Entity $parent, ?Entity $uploaders): Entity
	{
		$category = MediaCategoryFactory::new()->in($parent);
		if ($uploaders)
		{
			$category = $category
				->permitting(User::GROUP_REG, ['xfmg' => ['add' => 'reset']])
				->permitting($uploaders, ['xfmg' => ['add' => 'content_allow']]);
		}

		return $category->create(['title' => $this->leafTitle()]);
	}

	/**
	 * A place and a kind of park, mostly made up; every so often a real place, one in letters a
	 * search has to fold, or one in another script. One in forty is a title already given, so the
	 * same title turns up under different parents; any other title that would repeat one is made
	 * up afresh, so that few repeat by chance.
	 */
	private function leafTitle(): string
	{
		$n = count($this->given);
		if ($n >= 20 && $n % 40 === 0)
		{
			return $this->given[] = $this->given[mt_rand(0, $n - 1)];
		}

		$kind = self::KINDS[mt_rand(0, count(self::KINDS) - 1)];
		if ($n % 10 === 3)
		{
			$title = self::UNFOLDED[intdiv($n, 10) % count(self::UNFOLDED)] . ' ' . $kind;
		}
		else if ($n % 10 === 6)
		{
			$title = self::ACCENTED[intdiv($n, 10) % count(self::ACCENTED)] . ' ' . $kind;
		}
		else if ($n % 25 === 9)
		{
			$title = self::OTHER_SCRIPTS[intdiv($n, 25) % count(self::OTHER_SCRIPTS)];
		}
		else if ($n % 10 === 8)
		{
			$title = self::PLACES[mt_rand(0, count(self::PLACES) - 1)] . ' ' . $kind;
		}
		else
		{
			$title = $this->faker()->city() . ' ' . $kind;
		}

		for ($tries = 0; isset($this->taken[$title]) && $tries < 10; $tries++)
		{
			$title = $this->faker()->city() . ' ' . self::KINDS[mt_rand(0, count(self::KINDS) - 1)];
		}
		$title = mb_substr($title, 0, 100);
		$this->taken[$title] = true;

		return $this->given[] = $title;
	}

	private function numbered(array $names, int $i): string
	{
		$name = $names[$i % count($names)];

		return $i < count($names) ? $name : $name . ' ' . (intdiv($i, count($names)) + 1);
	}

	private function faker(): \Faker\Generator
	{
		return $this->context()->faker;
	}
}
