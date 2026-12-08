<?php namespace Tests\Fixtures;

use Hampel\Seeder\Factory\AbstractFactory;
use XF\Mvc\Entity\Entity;

/**
 * Captcha questions whose removal puts off work until the end of the request, as removing a
 * category does, and notes what it finds when that work runs.
 */
class SettlingFactory extends AbstractFactory
{
	protected $entity = 'XF:CaptchaQuestion';

	/** @var bool what settlesTogether() answers */
	public static $together = true;

	/** @var int[] the questions to look for when the put-off work runs */
	public static $questions = [];

	/** @var int|null a record another factory made, to look for too */
	public static $other;

	/** @var array[] what each run of the put-off work found: [questions left, other left] */
	public static $settled = [];

	public function definition()
	{
		return ['question' => 'Seeder test', 'answers' => ['yes']];
	}

	public static function settlesTogether(): bool
	{
		return static::$together;
	}

	public static function remove(Entity $entity): void
	{
		parent::remove($entity);

		\XF::runOnce('seeder-test-settle', function ()
		{
			$db = \XF::db();
			static::$settled[] = [
				(int) $db->fetchOne('SELECT COUNT(*) FROM xf_captcha_question WHERE captcha_question_id IN (' . $db->quote(static::$questions) . ')'),
				(int) $db->fetchOne('SELECT COUNT(*) FROM xf_captcha_question WHERE captcha_question_id = ?', static::$other),
			];
		});
	}
}
