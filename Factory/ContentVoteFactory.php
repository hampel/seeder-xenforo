<?php namespace Hampel\Seeder\Factory;

use XF\Entity\ContentVote;
use XF\Mvc\Entity\Entity;

/**
 * A member's vote on a suggestion, or on an answer in a question thread: an upvote unless down()
 * is used. It counts towards the content's score and its vote count, as a vote cast on the forum
 * does, and towards the author's vote score where XenForo counts one - for an answer, not for a
 * suggestion.
 *
 * Written through the entity and not XenForo's vote repository, which queues a webhook.
 *
 * By default it is a vote on a new suggestion in a new suggestion forum. Give the content with
 * `for()`: a thread whose type takes votes, or a reply in a question thread. The voter is drawn
 * from the members given to recycle(), leaving out the content's author and anyone who has voted
 * on it already; if nobody is left, a new member is made. It is dated after the content and after
 * the voter joined.
 *
 * Besides the vote's columns there is one attribute:
 *
 *     content  the thread or post voted on
 */
class ContentVoteFactory extends AbstractFactory
{
	protected $entity = 'XF:ContentVote';

	/**
	 * Each kind of content a vote can be on: [content type, id column, date column].
	 */
	private const CONTENT = [
		'XF:Thread' => ['thread', 'thread_id', 'post_date'],
		'XF:Post' => ['post', 'post_id', 'post_date'],
	];

	public function definition()
	{
		$context = $this->context();

		return [
			'content' => function ()
			{
				return ThreadFactory::new()->for(ForumFactory::new()->suggestion()->create())->create();
			},
			'content_type' => function (array $attributes)
			{
				return self::kind($attributes['content'])[0];
			},
			'content_id' => function (array $attributes)
			{
				return $attributes['content']->get(self::kind($attributes['content'])[1]);
			},
			'vote_user_id' => function (array $attributes)
			{
				return $this->pickVoter($attributes);
			},
			'score' => 1,
			'vote_date' => function (array $attributes) use ($context)
			{
				$voter = \XF::em()->find('XF:User', $attributes['vote_user_id']);
				$made = (int) $attributes['content']->get(self::kind($attributes['content'])[2]);

				return $context->timeline->after(max($made, $voter ? (int) $voter->register_date : 0));
			},
		];
	}

	/**
	 * On this thread or reply.
	 *
	 * @return static
	 */
	public function for(Entity $content)
	{
		self::kind($content);

		return $this->state(['content' => $content]);
	}

	/** @return static a downvote, where the content takes them */
	public function down() { return $this->state(['score' => -1]); }

	public static function describe(Entity $entity): array
	{
		return [
			'content_type' => $entity->content_type,
			'content_id' => $entity->content_id,
			'vote_user_id' => $entity->vote_user_id,
			'score' => $entity->score,
		];
	}

	public static function remove(Entity $entity): void
	{
		$content = $entity->Content;
		if ($content instanceof Entity)
		{
			static::silence($content);
		}

		parent::remove($entity);
	}

	protected function newEntity(array $attributes): Entity
	{
		/** @var Entity $content */
		$content = $attributes['content'];
		$voter = \XF::em()->find('XF:User', $attributes['vote_user_id']);
		if (!$voter)
		{
			throw new \InvalidArgumentException("A vote needs a member: there is no member {$attributes['vote_user_id']}");
		}

		$name = "{$attributes['content_type']} {$attributes['content_id']}";
		if (!$content->isContentVotingSupported())
		{
			throw new \InvalidArgumentException("Nobody can vote on {$name}: only a suggestion, or a reply in a question thread, takes votes");
		}
		if ($attributes['score'] < 0 && !$content->isContentDownvoteSupported())
		{
			throw new \InvalidArgumentException("{$name} takes no downvotes: its forum does not allow them");
		}
		if ($attributes['score'] !== 1 && $attributes['score'] !== -1)
		{
			throw new \InvalidArgumentException("A vote's score is 1 or -1, not {$attributes['score']}");
		}

		$handler = \XF::repository('XF:ContentVote')->getVoteHandler($attributes['content_type'], true);

		/** @var ContentVote $vote */
		$vote = \XF::em()->create($this->entity);
		$vote->content_type = $attributes['content_type'];
		$vote->content_id = $attributes['content_id'];
		$vote->vote_user_id = $voter->user_id;
		$vote->content_user_id = $handler->getContentUserId($content);
		$vote->is_content_user_counted = $handler->isCountedForContentUser($content);
		$vote->setVoteType($attributes['score'] > 0 ? ContentVote::VOTE_UP : ContentVote::VOTE_DOWN);
		$vote->vote_date = (int) $attributes['vote_date'];

		return $vote;
	}

	protected function store(Entity $entity): void
	{
		$taken = \XF::db()->fetchOne(
			'SELECT 1 FROM xf_content_vote WHERE content_type = ? AND content_id = ? AND vote_user_id = ?',
			[$entity->content_type, $entity->content_id, $entity->vote_user_id]
		);
		if ($taken)
		{
			throw new \InvalidArgumentException("Member {$entity->vote_user_id} has voted on {$entity->content_type} {$entity->content_id} already, and XenForo keeps one vote each");
		}

		// the save rewrites the content's score and count, which saves it
		$content = $entity->Content;
		if ($content instanceof Entity)
		{
			static::silence($content);
		}

		$entity->save();
	}

	protected function clockFor(Entity $entity): ?int
	{
		return $entity->vote_date;
	}

	/**
	 * @return array{string, string, string}
	 */
	private static function kind(Entity $content): array
	{
		$kind = self::CONTENT[$content->structure()->shortName] ?? null;
		if (!$kind)
		{
			throw new \InvalidArgumentException('A vote is on a thread or a reply, not ' . $content->structure()->shortName);
		}

		return $kind;
	}

	private function pickVoter(array $attributes): int
	{
		[$type, $column] = self::kind($attributes['content']);
		$content = $attributes['content'];

		$taken = \XF::db()->fetchAllColumn(
			'SELECT vote_user_id FROM xf_content_vote WHERE content_type = ? AND content_id = ?',
			[$type, $content->get($column)]
		);
		$taken[] = $content->user_id;
		$taken = array_flip(array_map('intval', $taken));

		$free = [];
		foreach ($this->recycled['XF:User'] ?? [] AS $user)
		{
			if (!isset($taken[$user->user_id]))
			{
				$free[] = $user->user_id;
			}
		}

		return $free ? $free[mt_rand(0, count($free) - 1)] : UserFactory::new()->create()->user_id;
	}
}
