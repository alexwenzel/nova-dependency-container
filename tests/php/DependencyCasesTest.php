<?php

namespace Alexwenzel\DependencyContainer\Tests;

use Alexwenzel\DependencyContainer\DependencyContainer;
use Alexwenzel\DependencyContainer\Tests\Fixtures\Post;
use Laravel\Nova\Http\Requests\NovaRequest;

/**
 * Validation and detail layers of tests/fixtures/dependency-cases.json.
 *
 * The table CHARACTERISES the current behaviour. Cases with a "deviation" pin results that differ
 * between form, validation and detail (known bugs, see the fixture's description); they are expected
 * as they are today, not skipped. A fix changes the expectation in the JSON first.
 */
class DependencyCasesTest extends TestCase
{
    public static function cases()
    {
        $data = [];
        foreach (static::dependencyCases() as $case) {
            $data[$case['id']] = [$case];
        }

        return $data;
    }

    /**
     * @dataProvider cases
     */
    public function test_serialized_dependencies_are_what_the_browser_receives(array $case)
    {
        $container = $this->container($case);

        $this->assertSame($case['serialized'], $container->jsonSerialize()['dependencies']);
    }

    /**
     * @dataProvider cases
     */
    public function test_validation_layer(array $case)
    {
        // raw request input without middleware (no ConvertEmptyStringsToNull)
        $request = NovaRequest::create('/', 'POST', $case['values']);

        $this->assertSame($case['expected']['validation'], $this->container($case)->areDependenciesSatisfied($request));
    }

    /**
     * @dataProvider cases
     */
    public function test_detail_layer(array $case)
    {
        $post = new Post();
        $post->setRawAttributes($case['values']);

        $container = $this->container($case);
        $container->resolveForDisplay($post);

        // DetailField.vue shows the container as soon as one dependency is satisfied
        $shown = false;
        foreach ($container->meta['dependencies'] as $dependency) {
            $shown = $shown || $dependency['satisfied'];
        }

        $this->assertSame($case['expected']['detail'], $shown);
    }

    private function container(array $case)
    {
        $container = DependencyContainer::make([]);
        foreach ($case['dependencies'] as $dependency) {
            $container = $container->{$dependency['method']}(...$dependency['args']);
        }

        return $container;
    }
}
