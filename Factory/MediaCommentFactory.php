<?php namespace Hampel\Seeder\Factory;

use Hampel\Seeder\Factory\Concerns\NeedsAddOn;
use XF\Mvc\Entity\Entity;

/**
 * A member's comment on a media item in XenForo Media Gallery, or with onAlbum() on an album. It
 * is visible, counts towards the item's or album's comments and its category's, and is dated after
 * the item or album, after the comments it already has and after its author joined - so its
 * comments are in the order they were made.
 *
 * Written through the entity and not the gallery's comment service, so nobody watching the item
 * is told. Its author is drawn from the members given to recycle(), and may be the item's own.
 */
class MediaCommentFactory extends AbstractFactory
{
	use NeedsAddOn;

	protected $entity = 'XFMG:Comment';

	public function definition()
	{
		$context = $this->context();

		return [
			'content_type' => 'xfmg_media',
			'content_id' => MediaFactory::new(),
			'user_id' => UserFactory::new(),
			'message' => function ()
			{
				return $this->context()->faker->paragraph(mt_rand(1, 3));
			},
			'comment_date' => function (array $attributes) use ($context)
			{
				$content = $this->content($attributes);
				$author = \XF::em()->find('XF:User', $attributes['user_id']);
				$made = $attributes['content_type'] === 'xfmg_album' ? $content->create_date : $content->media_date;

				// after the item or album, after the comments it already has, and not before its
				// author joined
				return $context->timeline->after(max(
					(int) $made, (int) $content->last_comment_date, $author ? $author->register_date : 0
				));
			},
		];
	}

	/** @return static awaiting approval by a moderator */
	public function moderated() { return $this->state(['comment_state' => 'moderated']); }

	/**
	 * On this album, or on a new one, or one of those given to for() or recycle(). An album
	 * anyone may view, unless it is given.
	 *
	 * @return static
	 */
	public function onAlbum(?Entity $album = null)
	{
		if ($album !== null && $album->structure()->shortName !== 'XFMG:Album')
		{
			throw new \InvalidArgumentException('onAlbum() takes an album, not ' . $album->structure()->shortName);
		}

		return $this->state([
			'content_type' => 'xfmg_album',
			'content_id' => $album ? $album->album_id : AlbumFactory::new(),
		]);
	}

	public static function describe(Entity $entity): array
	{
		return [
			$entity->content_type === 'xfmg_album' ? 'album_id' : 'media_id' => $entity->content_id,
			'user_id' => $entity->user_id,
		];
	}

	public static function remove(Entity $entity): void
	{
		self::silenceContent($entity);

		parent::remove($entity);
	}

	protected function newEntity(array $attributes): Entity
	{
		$content = $this->content($attributes);
		$author = \XF::em()->find('XF:User', $attributes['user_id']);
		if (!$author)
		{
			throw new \InvalidArgumentException("A comment needs an author: there is no member {$attributes['user_id']}");
		}

		$comment = $content->getNewComment();
		$this->fill($comment, ['username' => $author->username] + $attributes);

		return $comment;
	}

	protected function store(Entity $entity): void
	{
		self::silenceContent($entity);

		$entity->save();
	}

	protected function clockFor(Entity $entity): ?int
	{
		return $entity->comment_date;
	}

	/**
	 * Saving or removing a comment rewrites its item's or album's comment count and its
	 * category's, which saves both.
	 */
	protected static function silenceContent(Entity $comment): void
	{
		$content = $comment->Content;
		foreach ([$content, $content ? $content->Category : null] AS $touched)
		{
			if ($touched instanceof Entity)
			{
				static::silence($touched);
			}
		}
	}

	protected function content(array $attributes): Entity
	{
		self::needs('XFMG', 'Media comments');

		[$entity, $name] = $attributes['content_type'] === 'xfmg_album'
			? ['XFMG:Album', 'album']
			: ['XFMG:MediaItem', 'media item'];

		$content = \XF::em()->find($entity, $attributes['content_id']);
		if (!$content)
		{
			throw new \InvalidArgumentException("A comment needs a {$name}: there is no {$name} {$attributes['content_id']}");
		}

		return $content;
	}
}
