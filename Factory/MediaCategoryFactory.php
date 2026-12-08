<?php namespace Hampel\Seeder\Factory;

use Hampel\Seeder\Factory\Concerns\BuildsCategories;
use Hampel\Seeder\Factory\Concerns\NeedsAddOn;
use XF\Mvc\Entity\Entity;

/**
 * A category in XenForo Media Gallery, of the kind that holds media items directly. Use
 * forAlbums() for one that holds albums and container() for one that holds only other categories.
 *
 *     $parent = MediaCategoryFactory::new()->container()->create();
 *     MediaCategoryFactory::new()->in($parent)->count(3)->create();
 *
 * `permitting()` sets what a user group may do in the category, as the control panel's category
 * permissions do. Those settings go with the category when it is removed.
 */
class MediaCategoryFactory extends AbstractFactory
{
	use BuildsCategories;
	use NeedsAddOn;

	private const NEEDS = ['XFMG', 'Media categories'];

	protected $entity = 'XFMG:Category';

	private const TITLES = [
		'Landscapes', 'Members\' cars', 'Events', 'Workshops', 'Wildlife', 'Meet-ups', 'Projects', 'Screenshots',
		'Portraits', 'Architecture', 'Night sky', 'Macro', 'Street', 'Travel', 'Black and white', 'Gardens',
		'Machinery', 'Restorations', 'Club days', 'Before and after', 'Tutorials', 'Workbench', 'Seasons', 'Archive',
	];

	public function definition()
	{
		return [
			'title' => self::TITLES[mt_rand(0, count(self::TITLES) - 1)],
			'description' => $this->context()->faker->sentence(),
			'category_type' => 'media',
			'display_order' => mt_rand(1, 20) * 10,
		];
	}

	/** @return static a category that holds albums, not media items */
	public function forAlbums() { return $this->state(['category_type' => 'album']); }

	/** @return static a category that holds only other categories */
	public function container() { return $this->state(['category_type' => 'container']); }

	public static function describe(Entity $entity): array
	{
		return ['title' => $entity->title, 'category_type' => $entity->category_type]
			+ ($entity->parent_category_id ? ['parent_category_id' => $entity->parent_category_id] : []);
	}
}
