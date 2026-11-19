<?php namespace Tests\Fixtures;

use Hampel\Seeder\Factory\AbstractBulkFactory;

/**
 * A bulk factory over a table whose key is long text: banned email addresses, a varchar(120)
 * primary key, so a key can be longer than the record table's column once was.
 */
class LongKeyFactory extends AbstractBulkFactory
{
	protected $entity = 'XF:BanEmail';

	/** @var string[] the addresses to write */
	public static $emails = [];

	protected function rows(): iterable
	{
		foreach (self::$emails AS $email)
		{
			yield ['banned_email' => $email, 'create_user_id' => 0, 'create_date' => time(), 'reason' => 'Seeder test'];
		}
	}
}
