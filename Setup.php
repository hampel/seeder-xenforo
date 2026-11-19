<?php namespace Hampel\Seeder;

use XF\AddOn\AbstractSetup;
use XF\AddOn\StepRunnerInstallTrait;
use XF\AddOn\StepRunnerUninstallTrait;
use XF\AddOn\StepRunnerUpgradeTrait;
use Hampel\Seeder\Record\TableRecorder;
use XF\Db\Schema\Alter;
use XF\Db\Schema\Create;

class Setup extends AbstractSetup
{
	use StepRunnerInstallTrait;
	use StepRunnerUpgradeTrait;
	use StepRunnerUninstallTrait;

	public function installStep1()
	{
		$this->schemaManager()->createTable('xf_hampel_seeder_record', function (Create $table)
		{
			$table->addColumn('record_id', 'int')->autoIncrement();
			$table->addColumn('batch', 'varchar', 50);
			$table->addColumn('entity', 'varchar', 100);
			$table->addColumn('entity_id', 'varbinary', TableRecorder::KEY_WIDTH);
			$table->addColumn('factory', 'varchar', 150)->nullable();
			$table->addColumn('record_date', 'int')->setDefault(0);

			$table->addKey(['batch', 'record_id']);
			$table->addUniqueKey(['entity', 'entity_id']);
		});
	}

	/**
	 * 1.0.0b12: a key longer than 100 bytes was cut short as it was recorded, so the clean missed
	 * its row; widen the column to the width the recorder now refuses past.
	 */
	public function upgrade1000042Step1()
	{
		$this->schemaManager()->alterTable('xf_hampel_seeder_record', function (Alter $table)
		{
			$table->changeColumn('entity_id', 'varbinary', TableRecorder::KEY_WIDTH);
		});
	}

	public function uninstallStep1()
	{
		$this->schemaManager()->dropTable('xf_hampel_seeder_record');
	}

	public function checkRequirements(&$errors = [], &$warnings = [])
	{
		// a release built without its Composer tree fatals on first use, so decline to install it
		$vendorDirectory = sprintf("%s/vendor", $this->addOn->getAddOnDirectory());
		if (!file_exists($vendorDirectory))
		{
			$errors[] = "vendor folder does not exist - cannot proceed with addon install";
		}
	}
}
