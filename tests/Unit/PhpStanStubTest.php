<?php namespace Tests\Unit;

use Hampel\Seeder\Config;
use Hampel\Seeder\Faker\XenForoProvider;
use Tests\TestCase;

/**
 * phpstan/faker.stub lets another add-on's analysis see the methods Seeder adds to Faker. A stub's
 * docblock replaces the class's own rather than adding to it, so the stub carries Faker's
 * @method lines as well as Seeder's, and has to be kept level with both. Its arrays carry value
 * types that Faker's and the provider's do not, so both sides are compared with every array type
 * put back to array.
 */
class PhpStanStubTest extends TestCase
{
	private const STUB = __DIR__ . '/../../phpstan/faker.stub';

	public function test_the_stub_declares_every_method_faker_declares()
	{
		$generator = (string) file_get_contents(__DIR__ . '/../../vendor/fakerphp/faker/src/Faker/Generator.php');
		preg_match_all('/^ \* (@method .+)$/m', $generator, $faker);

		$this->assertGreaterThan(100, count($faker[1]), 'Faker\'s own list was read');
		$this->assertSame([], self::missing($faker[1], $this->stubLines()),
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
		$this->assertSame([], self::missing($expected, $this->stubLines()),
			'add the provider\'s new or changed methods to phpstan/faker.stub');
	}

	public function test_every_array_in_the_stub_has_a_value_type()
	{
		// PHPStan reports a bare array in a stub from level 6 as missingType.iterableValue, and a
		// consumer cannot ignore an error in a stub file
		$stub = (string) file_get_contents(self::STUB);
		preg_match_all('/^ \* (@(?:method|property) .+)$/m', $stub, $lines);
		$bare = preg_grep('/(?<![$\w])array(?![<\w])/', $lines[1]);

		$this->assertGreaterThan(100, count($lines[1]));
		$this->assertSame([], array_values($bare), 'give each array in phpstan/faker.stub a value type');
	}

	public function test_a_method_asked_for_text_returns_a_string()
	{
		// words(2, true) is a string, and typed as a union it cannot be passed where one is expected
		$stub = (string) file_get_contents(self::STUB);
		$pattern = '/^ \* @method (.+) (\w+)\([^)]*\$asText = false\)$/m';
		preg_match_all($pattern, $stub, $lines, PREG_SET_ORDER);

		$this->assertCount(3, $lines, 'words(), sentences() and paragraphs()');
		foreach ($lines AS [, $type, $method])
		{
			$this->assertSame('($asText is true ? string : list<string>)', $type, $method . '()');
		}
	}

	public function test_the_fallback_methods_it_declares_resolve_under_the_default_locale()
	{
		// catchPhrase() and bs() are in neither list above: only en_US's company provider has
		// them, and en_AU, which has none, falls back to it
		$stub = $this->stubLines();
		$faker = \Faker\Factory::create(Config::DEFAULT_LOCALE);

		$this->assertFalse(class_exists('Faker\\Provider\\' . Config::DEFAULT_LOCALE . '\\Company'),
			'the default locale now has a company provider of its own');
		foreach (['catchPhrase', 'bs'] AS $method)
		{
			$this->assertContains('@method string ' . $method . '()', $stub);
			$this->assertTrue(method_exists('Faker\\Provider\\en_US\\Company', $method), $method . '()');
			$this->assertIsString($faker->{$method}(), $method . '()');
			$this->assertNotSame('', $faker->{$method}(), $method . '()');
		}
	}

	/**
	 * @param string[] $declared
	 * @param string[] $stub
	 *
	 * @return string[] the declared lines the stub lacks, array types aside
	 */
	private static function missing(array $declared, array $stub): array
	{
		return array_values(array_diff(
			array_map([self::class, 'untyped'], $declared),
			array_map([self::class, 'untyped'], $stub)
		));
	}

	/**
	 * The line as Faker or the provider declares it: a conditional return back to the union of
	 * its branches, and list<string>, array<string, string> and string[] all back to array.
	 */
	private static function untyped(string $line): string
	{
		$line = (string) preg_replace('/\(\$\w+ is \w+ \? ([^:]+) : ([^)]+)\)/', '$2|$1', $line);

		return (string) preg_replace(['/\b(?:list|array)<[^>]*>/', '/\b\w+\[\]/'], 'array', $line);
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
