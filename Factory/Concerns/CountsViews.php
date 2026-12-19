<?php namespace Hampel\Seeder\Factory\Concerns;

use Hampel\Seeder\Clock;
use XF\Mvc\Entity\Entity;
use XF\Repository\ActivityLogRepository;

/**
 * For a factory whose content XenForo counts the views of, by the day, to work out what is
 * trending. The views are added to the content's own count and to XenForo's content activity log,
 * as XenForo does when it tallies the pages viewed.
 *
 * The attributes are:
 *
 *     views       how many views it has had, 0 for none - see viewed()
 *     viewed_on   a moment in the day they all fall on; null to spread them
 */
trait CountsViews
{
	/**
	 * Viewed so many times: all on one day, or spread over the days from its own date to today.
	 *
	 * The day is XenForo's, which is a day in UTC. It cannot be in the future or before the
	 * content's own - so where the day matters, give the content a date as well.
	 *
	 * XenForo keeps activity for a number of days, 30 unless the forum changed it. Views older than
	 * that are in the content's count and not in the log, where XenForo would have pruned them.
	 *
	 * @param int      $views
	 * @param int|null $date a moment in the day they all fall on
	 *
	 * @return static
	 */
	public function viewed(int $views, ?int $date = null)
	{
		return $this->state(['views' => $views, 'viewed_on' => $date]);
	}

	/**
	 * Take the views out of the attributes, which are otherwise the entity's columns, and say how
	 * many fall on each day. Worked out before the content is saved, so views it cannot have had
	 * are refused with nothing made.
	 *
	 * @param int $contentDate when the content is from
	 *
	 * @return array<int, int> the start of each day => views, with no day of none
	 */
	protected static function takeViews(array &$attributes, int $contentDate): array
	{
		$views = (int) ($attributes['views'] ?? 0);
		$on = $attributes['viewed_on'] ?? null;
		unset($attributes['views'], $attributes['viewed_on']);

		if ($views < 0)
		{
			throw new \InvalidArgumentException("Content cannot have been viewed {$views} times");
		}
		if (!$views)
		{
			return [];
		}

		$day = function (int $time) { return $time - $time % 86400; };
		$first = $day($contentDate);
		$today = $day(time());

		if ($on !== null)
		{
			$on = $day((int) $on);
			if ($on < $first || $on > $today)
			{
				throw new \InvalidArgumentException(sprintf(
					'Content from %s cannot have been viewed on %s: the day must be no earlier than its own and no later than today',
					gmdate('Y-m-d', $first), gmdate('Y-m-d', $on)
				));
			}

			return [$on => $views];
		}

		// some days busier than others; each day is the difference between two rounded running
		// totals, so the days always add up to the views asked for
		$weights = [];
		for ($date = $first; $date <= $today; $date += 86400)
		{
			$weights[$date] = mt_rand(50, 150);
		}
		$weights = $weights ?: [$today => 1];

		$total = array_sum($weights);
		$weight = $given = 0;
		$days = [];
		foreach ($weights AS $date => $share)
		{
			$weight += $share;
			$sofar = (int) round($views * $weight / $total);
			if ($sofar > $given)
			{
				$days[$date] = $sofar - $given;
			}
			$given = $sofar;
		}

		return $days;
	}

	/**
	 * @param array<int, int> $days from takeViews()
	 */
	protected static function addViews(Entity $content, array $days): void
	{
		if (!$days)
		{
			return;
		}

		$content->fastUpdate('view_count', $content->view_count + array_sum($days));

		// by the real clock: XenForo keeps out of the log what is older than it keeps, and the
		// content is saved with the clock moved back to its own date
		Clock::at(time(), function () use ($content, $days)
		{
			$log = \XF::repository(ActivityLogRepository::class);
			foreach ($days AS $date => $views)
			{
				$log->log($content, $date, ['view_count' => $views]);
			}
		});
	}
}
