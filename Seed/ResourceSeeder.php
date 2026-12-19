<?php namespace Hampel\Seeder\Seed;

use Hampel\Seeder\Factory\ForumFactory;
use Hampel\Seeder\Factory\PreRegRatingFactory;
use Hampel\Seeder\Factory\ResourceCategoryFactory;
use Hampel\Seeder\Factory\ResourceFactory;
use Hampel\Seeder\Factory\ResourceRatingFactory;
use Hampel\Seeder\Factory\UserFactory;
use XF\Entity\User;

/**
 * Resources in XenForo Resource Manager, which has to be installed.
 *
 * Parameters:
 *
 *     resources    how many (6)
 *     categories   how many categories to create for them (1)
 *     category     an existing resource category's id, to use it instead of creating any
 *     parent       1 for the categories to be made inside a new category of their own (0)
 *     hidden       1 for guests not to be able to view the categories made, or their parent
 *                  and everything in it (0)
 *     authors      how many members to create as their authors (3)
 *     reviews      how many ratings with a written review each resource gets (0)
 *     ratings      how many ratings with nothing written each resource gets as well (0)
 *     guests       how many ratings each resource gets from a guest before registering, each
 *                  now a new member awaiting approval (0); see notices() for when approving
 *                  one makes nothing
 *     featured     how many of the resources are featured (0)
 *     views        the views the first resource has had; the second has half as many, the third a
 *                  third, and so on, featured ones first. Spread over the days from each
 *                  resource's date to today (0)
 *     discussions  1 for each resource to have a discussion thread, in a forum made for them (0)
 *     forum        the node id of an existing forum for those threads, instead of a new one
 *
 * With an existing `category`, its own discussion forum setting decides whether resources get
 * threads; `discussions` and `forum` apply to the categories this seeder makes.
 *
 * Every resource is visible and has no file. A rating is by one of the other authors, or by a
 * new member where a resource needs more of them than there are. A guest's rating is not made:
 * it waits in the approval queue with its member, and is made only when they are approved.
 * Nobody is alerted or mailed.
 */
class ResourceSeeder extends AbstractSeeder
{
	public function run()
	{
		if (!\XF::isAddOnActive('XFRM'))
		{
			throw new \InvalidArgumentException('The Resource seeder needs XenForo Resource Manager (XFRM), which is not installed and active on this forum');
		}

		$existing = $this->param('category');
		if ($existing !== null)
		{
			$category = \XF::em()->find('XFRM:Category', $existing);
			if (!$category)
			{
				throw new \InvalidArgumentException("There is no resource category {$existing}");
			}
			$categories = [$category];
		}
		else
		{
			$factory = ResourceCategoryFactory::new()->count(max(1, $this->count('categories', 1)));
			if ($this->count('discussions', 0) || $this->param('forum') !== null)
			{
				$factory = $factory->withDiscussionForum($this->forum());
			}

			$hidden = $this->count('hidden', 0) ? [User::GROUP_GUEST, ['resource' => ['view' => 'reset']]] : null;
			if ($this->count('parent', 0))
			{
				$parent = ResourceCategoryFactory::new();
				$factory = $factory->in(($hidden ? $parent->permitting(...$hidden) : $parent)->create());
			}
			else if ($hidden)
			{
				$factory = $factory->permitting(...$hidden);
			}
			$categories = $factory->create();
		}

		$authors = UserFactory::new()->count(max(1, $this->count('authors', 3)))->create();

		$resources = ResourceFactory::new()->recycle($categories)->recycle($authors);
		$views = $this->count('views', 0);
		if ($views)
		{
			$resources = $resources->state($this->fallingViews($views));
		}
		$count = $this->count('resources', 6);
		$featured = min($count, $this->count('featured', 0));

		$made = array_merge(
			$resources->featured()->count($featured)->create()->toArray(),
			$resources->count($count - $featured)->create()->toArray()
		);

		$reviews = $this->count('reviews', 0);
		$ratings = $this->count('ratings', 0);
		// those made to rate one resource can rate the next as well
		$raters = [];
		foreach ($authors AS $author)
		{
			$raters[$author->user_id] = $author;
		}
		foreach ($made AS $resource)
		{
			foreach ([[$reviews, false], [$ratings, true]] AS [$wanted, $bare])
			{
				for ($i = 0; $i < $wanted; $i++)
				{
					$factory = ResourceRatingFactory::new()->for($resource)->recycle($raters);
					$rating = ($bare ? $factory->withoutReview() : $factory)->create();
					$raters[$rating->user_id] = $rating->User;
				}
			}

			PreRegRatingFactory::new()->for($resource)->count($this->count('guests', 0))->create();
		}
	}

	public function notices(): array
	{
		if (!$this->count('guests', 0) || !empty(\XF::options()->preRegAction['enabled']))
		{
			return [];
		}

		return ['guests: this forum does not let guests act before registering (the "preRegAction" option is off, as it is '
			. 'when XenForo is installed). The held ratings are made and shown in the approval queue, but approving a member '
			. 'deletes their rating and makes nothing. Turn the option on for approving to complete them.'];
	}

	/**
	 * The forum the discussion threads go in: the one named, or one made for them.
	 */
	private function forum()
	{
		$nodeId = $this->param('forum');
		if ($nodeId === null)
		{
			return ForumFactory::new()->create(['title' => 'Resource discussions']);
		}

		return $this->existingForum($nodeId);
	}
}
