<?php namespace Tests\Unit;

use Hampel\Seeder\Faker\XenForoProvider;
use Tests\TestCase;

/**
 * phpstan/faker.stub lets another add-on's analysis see the methods Seeder adds to Faker. A stub's
 * docblock replaces the class's own rather than adding to it, so the stub carries Faker's
 * @method lines as well as Seeder's, and has to be kept level with both.
 */
class PhpStanStubTest extends TestCase
{
	private const STUB = __DIR__ . '/../../phpstan/faker.stub';

	public function test_the_stub_declares_every_method_faker_declares()
	{
		$generator = (string) file_get_contents(__DIR__ . '/../../vendor/fakerphp/faker/src/Faker/Generator.php');
		preg_match_all('/^ \* (@method .+)$/m', $generator, $faker);

		$this->assertGreaterThan(100, count($faker[1]), 'Faker\'s own list was read');
		$this->assertSame([], array_values(array_diff($faker[1], $this->stubLines())),
			'regenerate phpstan/faker.stub: Faker has changed');
	}

	public function test_the_stub_declares_every_method_the_forum_provider_adds()
	{
		$expected = [];
		foreach ((new \ReflectionClass(XenForoProvider::class))->getMethods(\ReflectionMethod::IS_PUBLIC) AS $method)
		{
			if ($method->getDeclaringClass()->getName() === XenForoProvider::class && !$method->isConstructor() && !$method->isStatic())
			{
				$expected[] = self::line($method);
			}
		}

		$this->assertNotEmpty($expected);
		$this->assertSame([], array_values(array_diff($expected, $this->stubLines())),
			'add the provider\'s new or changed methods to phpstan/faker.stub');
	}

	private static function line(\ReflectionMethod $method): string
	{
		$parameters = [];
		foreach ($method->getParameters() AS $parameter)
		{
			$text = $parameter->getType() . ' $' . $parameter->getName();
			if ($parameter->isDefaultValueAvailable())
			{
				$default = $parameter->getDefaultValue();
				$text .= ' = ' . ($default === null ? 'null' : (is_array($default) && !$default ? '[]' : var_export($default, true)));
			}
			$parameters[] = $text;
		}

		return sprintf('@method %s %s(%s)', $method->getReturnType(), $method->getName(), implode(', ', $parameters));
	}

	/**
	 * @return string[]
	 */
	private function stubLines(): array
	{
		preg_match_all('/^ \* (@method .+)$/m', (string) file_get_contents(self::STUB), $lines);

		return $lines[1];
	}
}
