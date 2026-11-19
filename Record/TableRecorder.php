<?php namespace Hampel\Seeder\Record;

use Hampel\Seeder\Recorder;
use XF\Mvc\Entity\Entity;

/**
 * Records each entity as a row in xf_hampel_seeder_record, under one batch name, so that
 * seeder:clean can remove exactly what a run created.
 */
class TableRecorder implements Recorder
{
	public const TABLE = 'xf_hampel_seeder_record';

	/**
	 * The most bytes a recorded key may take, as EntityKey encodes it: a compound key is JSON and a
	 * binary value base64, so a column's own width is not the limit. A key that will not fit is
	 * refused, never cut short - a key cut short matches no row, and the clean leaves the row behind
	 * and counts it as already gone.
	 */
	public const KEY_WIDTH = 1024;

	/** @var string */
	protected $batch;

	public function __construct(string $batch)
	{
		if (!self::isValidBatchName($batch))
		{
			throw new \InvalidArgumentException(
				"'{$batch}' is not a batch name: use 1 to 50 letters, digits, dots, hyphens or underscores"
			);
		}

		$this->batch = $batch;
	}

	public static function isValidBatchName(string $batch): bool
	{
		return (bool) preg_match('/^[A-Za-z0-9._-]{1,50}$/', $batch);
	}

	public function getBatch(): string
	{
		return $this->batch;
	}

	/**
	 * A plain insert rather than an entity save: this runs once per seeded entity. The date is the
	 * real one - a factory moves XenForo's clock while it saves, and a record is not content.
	 *
	 * Recording the same entity twice is ignored. It stays in the batch that recorded it first.
	 */
	public function record(Entity $entity, ?string $factory = null): void
	{
		$shortName = $entity->structure()->shortName;
		$key = EntityKey::of($entity);
		self::assertFits($shortName, $key);

		\XF::db()->insert(self::TABLE, [
			'batch' => $this->batch,
			'entity' => $shortName,
			'entity_id' => $key,
			'factory' => $factory,
			'record_date' => time(),
		], false, false, 'IGNORE');
	}

	/**
	 * Every key is checked before any is recorded, so a refusal records nothing of the chunk - and
	 * a bulk factory records before it writes, so nothing of it is written either.
	 */
	public function recordRows(string $entity, array $keys, ?string $factory = null): void
	{
		$encoded = [];
		foreach ($keys AS $key)
		{
			$encoded[] = $id = EntityKey::encode($key);
			self::assertFits($entity, $id);
		}

		$now = time();
		$rows = [];
		foreach ($encoded AS $id)
		{
			$rows[] = [
				'batch' => $this->batch,
				'entity' => $entity,
				'entity_id' => $id,
				'factory' => $factory,
				'record_date' => $now,
			];
		}

		if ($rows)
		{
			\XF::db()->insertBulk(self::TABLE, $rows, false, false, 'IGNORE');
		}
	}

	private static function assertFits(string $entity, string $key): void
	{
		if (strlen($key) > self::KEY_WIDTH)
		{
			throw new \LengthException(sprintf(
				"Seeder cannot record a %s whose key takes %d bytes: a recorded key may take at most %d, "
				. "so the clean could not find it again. Give it a shorter key",
				$entity, strlen($key), self::KEY_WIDTH
			));
		}
	}
}
