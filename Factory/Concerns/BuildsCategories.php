<?php namespace Hampel\Seeder\Factory\Concerns;

use Hampel\Seeder\Factory\UserGroupFactory;
use XF\Mvc\Entity\Entity;

/**
 * For a factory whose entity is a category in a tree of its own with permissions of its own, as
 * Media Gallery's and Resource Manager's are.
 *
 * **A parent is placed in the tree before a category is saved inside it.** XenForo works out a
 * category's `lft` and `rgt` at the end of the request, and until then a new category has none,
 * so it refuses any category given it as a parent ("Please select a valid parent"), as it does a
 * node - see `BuildsNodes`. Placing it rebuilds the whole tree, so it is done only when a parent
 * with no place yet is about to be used, not after every save: a tree of thousands made a level at
 * a time is rebuilt once a level, and once more when the batch is cleaned.
 */
trait BuildsCategories
{
	/** @var \WeakMap the permissions each unsaved category is to be given: [user group id => [...]] */
	private static $pendingPermissions;

	/**
	 * Removing a category rebuilds the whole tree at the end of the request. Removing a batch's
	 * categories one request at a time rebuilt it once for each - six minutes for 3,347 - so a run
	 * of them is finished together, which rebuilds it once.
	 */
	public static function settlesTogether(): bool
	{
		return true;
	}

	/**
	 * Inside this category, which must be a saved one of the same kind.
	 *
	 * @return static
	 */
	public function in(Entity $parent)
	{
		if ($parent->structure()->shortName !== $this->entity || !$parent->exists())
		{
			throw new \InvalidArgumentException("A category goes inside a saved {$this->entity} category");
		}

		return $this->state(['parent_category_id' => (int) $parent->getEntityId()]);
	}

	/**
	 * What one user group may do in the category, as the control panel's category permissions set
	 * it: `[permission group => [permission id => value]]`, with `'content_allow'`, `'reset'` or
	 * `'deny'` for a flag and a number for a limit. The group may be one the forum already had -
	 * `'reset'` on `view` for guests hides the category, and every category inside it, from them.
	 * XenForo deletes these settings with the category.
	 *
	 * @param int|Entity $userGroup a saved user group or its id
	 *
	 * @return static
	 */
	public function permitting($userGroup, array $permissions)
	{
		$groupId = $userGroup instanceof Entity ? (int) $userGroup->user_group_id : (int) $userGroup;
		if (!$groupId || !\XF::em()->find('XF:UserGroup', $groupId))
		{
			throw new \InvalidArgumentException('Category permissions are given to a saved user group');
		}

		return $this->state(function (array $attributes) use ($groupId, $permissions)
		{
			$given = $attributes['group_permissions'] ?? [];
			$given[$groupId] = array_replace_recursive($given[$groupId] ?? [], $permissions);

			return ['group_permissions' => $given];
		});
	}

	protected function newEntity(array $attributes): Entity
	{
		self::needs(...self::NEEDS);

		$permissions = $attributes['group_permissions'] ?? [];
		unset($attributes['group_permissions']);

		$category = parent::newEntity($attributes);

		if ($permissions)
		{
			foreach ($permissions AS $groupId => $values)
			{
				$permissions[$groupId] = UserGroupFactory::checkPermissions($values, $category->structure()->contentType);
			}
			self::$pendingPermissions = self::$pendingPermissions ?? new \WeakMap();
			self::$pendingPermissions[$category] = $permissions;
		}

		return $category;
	}

	protected function store(Entity $entity): void
	{
		$this->placeParent($entity);
		$entity->save();

		$permissions = self::$pendingPermissions[$entity] ?? [];
		try
		{
			foreach ($permissions AS $groupId => $values)
			{
				UserGroupFactory::writeContentPermissions(
					\XF::em()->find('XF:UserGroup', $groupId), $entity->structure()->contentType, (int) $entity->getEntityId(), $values
				);
			}
		}
		catch (\Throwable $e)
		{
			// the category is saved and not yet recorded: left now, nothing would ever remove it
			static::remove($entity);

			throw $e;
		}
	}

	/**
	 * Run XenForo's deferred rebuild of the tree now if the category's parent has no place in it
	 * yet. The rebuild gives every category already loaded its place, the parent included.
	 */
	private function placeParent(Entity $category): void
	{
		$parentId = (int) $category->parent_category_id;
		if (!$parentId)
		{
			return;
		}

		$parent = $category->em()->find($category->structure()->shortName, $parentId);
		if ($parent && !$parent->rgt)
		{
			\XF::triggerRunOnce();
		}
	}
}
