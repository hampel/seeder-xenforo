<?php namespace Hampel\Seeder\Factory;

use Hampel\Seeder\Factory\Concerns\NeedsAddOn;
use XF\Mvc\Entity\Entity;

/**
 * A rating of a resource in XenForo Resource Manager made by a guest before registering: what
 * XenForo keeps when a guest rates a resource and is asked to register first. Nothing is rated
 * yet - the rating is held for the member until they can complete it.
 *
 * By default the guest has since registered and is awaiting approval, so the member is in the
 * approval queue with the rating shown beside them, as XenForo shows it. A member made for it
 * registered in the last 20 days, and rated a few minutes before. `guest()` is a rating by a
 * guest who has not registered at all, which nothing on the forum shows.
 *
 * **Approving the member completes the rating**: XenForo then rates the resource through the
 * Resource Manager's service, which alerts the resource's author and the new member. That is the
 * forum acting, not Seeder - nothing is completed or sent by seeding. **Only where the forum's
 * `preRegAction` option is on**, though, and it is off when XenForo is installed: with it off,
 * approving deletes the held rating and makes nothing. The row is written either way.
 *
 * **XenForo keeps one for each member**, so a second for the same member is refused. **And it
 * prunes them at 21 days**: one dated before that goes at the next daily clean-up, whether or
 * not the batch is cleaned. Give `for()` a member who registered long ago and that is now.
 */
class PreRegRatingFactory extends AbstractFactory
{
	use NeedsAddOn;

	protected $entity = 'XF:PreRegAction';

	/** XFRM's handler for a rating, as XenForo names it in the action */
	public const ACTION = 'XFRM:ResourceItem\Rate';

	public function definition()
	{
		return [
			'content_id' => ResourceFactory::new(),
			'user_id' => UserFactory::new()->moderated()->state([
				'register_date' => function ()
				{
					return time() - mt_rand(3600, 20 * 86400);
				},
			]),
			'action_class' => self::ACTION,
			'rating' => function ()
			{
				return [5, 5, 5, 5, 4, 4, 4, 3, 2, 1][mt_rand(0, 9)];
			},
			'message' => function ()
			{
				return $this->context()->faker->paragraph(mt_rand(2, 4));
			},
			'is_anonymous' => false,
			'ip_address' => function ()
			{
				return \XF\Util\Ip::stringToBinary($this->context()->faker->documentationIp(), false);
			},
			// a few minutes before the member registered, or for a guest, in the last 20 days
			'last_update' => function (array $attributes)
			{
				$member = $attributes['user_id'] ? \XF::em()->find('XF:User', $attributes['user_id']) : null;
				$registered = $member ? (int) $member->register_date : time() - mt_rand(3600, 20 * 86400);

				return $registered - mt_rand(60, 1800);
			},
		];
	}

	/** @return static by a guest who has not registered */
	public function guest() { return $this->state(['user_id' => null]); }

	/** @return static with this many stars, 1 to 5 */
	public function rating(int $stars)
	{
		if ($stars < 1 || $stars > 5)
		{
			throw new \InvalidArgumentException("A rating is 1 to 5 stars, not {$stars}");
		}

		return $this->state(['rating' => $stars]);
	}

	/** @return static a rating alone, with nothing written */
	public function withoutReview() { return $this->state(['message' => '']); }

	/** @return static to be shown without the member's name, where the forum allows that */
	public function anonymous() { return $this->state(['is_anonymous' => true]); }

	public static function describe(Entity $entity): array
	{
		return [
			'action_class' => $entity->action_class,
			'content_id' => $entity->content_id,
			'user_id' => $entity->user_id,
		];
	}

	protected function newEntity(array $attributes): Entity
	{
		self::needs('XFRM', 'Ratings made before registering');

		if (!\XF::em()->find('XFRM:ResourceItem', $attributes['content_id']))
		{
			throw new \InvalidArgumentException("A rating needs a resource: there is no resource {$attributes['content_id']}");
		}
		if ($attributes['user_id'] !== null && !\XF::em()->find('XF:User', $attributes['user_id']))
		{
			throw new \InvalidArgumentException("There is no member {$attributes['user_id']}");
		}

		// what the Resource Manager keeps for a guest's rating, in its own keys
		$attributes['action_data'] = [
			'rating' => $attributes['rating'],
			'message' => $attributes['message'],
			'custom_fields' => [],
			'is_anonymous' => (bool) $attributes['is_anonymous'],
		];
		unset($attributes['rating'], $attributes['message'], $attributes['is_anonymous']);

		return parent::newEntity($attributes);
	}

	protected function store(Entity $entity): void
	{
		if ($entity->user_id && \XF::em()->getFinder('XF:PreRegAction')->where('user_id', $entity->user_id)->total())
		{
			throw new \InvalidArgumentException("XenForo keeps one action for each member before they register, and member {$entity->user_id} has one");
		}

		$entity->save();
	}

	protected function clockFor(Entity $entity): ?int
	{
		return $entity->last_update;
	}
}
