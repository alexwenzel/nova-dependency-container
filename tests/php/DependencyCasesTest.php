<?php

namespace Alexwenzel\DependencyContainer\Tests;

use Alexwenzel\DependencyContainer\DependencyContainer;
use Alexwenzel\DependencyContainer\Tests\Fixtures\Post;
use Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull;
use Illuminate\Foundation\Http\Middleware\TrimStrings;
use Laravel\Nova\Http\Requests\NovaRequest;

/**
 * Validation, validation_http and detail layers of tests/fixtures/dependency-cases.json.
 *
 * The table describes the target behaviour (alexwenzel/nova-components#38): every layer gives the
 * same answer for the same input. A behaviour change flips the expectation in the JSON first.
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
    public function test_validation_http_layer(array $case)
    {
        // the same values as a Nova form submits them: strings, after TrimStrings and ConvertEmptyStringsToNull
        $request = $this->browserRequest($case['values']);

        $this->assertSame($case['expected']['validation_http'], $this->container($case)->areDependenciesSatisfied($request));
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

        // DetailField.vue shows the container only when every dependency is satisfied
        $dependencies = $container->meta['dependencies'];
        $shown = count($dependencies) > 0;
        foreach ($dependencies as $dependency) {
            $shown = $shown && $dependency['satisfied'];
        }

        $this->assertSame($case['expected']['detail'], $shown);
    }

    /**
     * The request as a Nova form submits the case values: every value as a FormData string, then the
     * input middleware of a default Laravel app (TrimStrings, ConvertEmptyStringsToNull). See the
     * fixture's description for the conversion rule.
     */
    private function browserRequest(array $values)
    {
        $input = [];
        foreach ($values as $attribute => $value) {
            $input[$attribute] = static::asFormData($value);
        }

        $request = NovaRequest::create('/', 'POST', $input);
        foreach ([new TrimStrings(), new ConvertEmptyStringsToNull()] as $middleware) {
            $middleware->handle($request, function () {
                //
            });
        }

        return $request;
    }

    /**
     * A typed case value as Nova's form fields append it to FormData.
     */
    private static function asFormData($value)
    {
        if ($value === null) {
            return ''; // an empty Text/Number/Select field sends "" (its default value, Select: value ?? '')
        }
        if (is_bool($value)) {
            return $value ? '1' : '0'; // Boolean field: +checked
        }
        if (is_array($value)) {
            return json_encode($value); // MultiSelect / BooleanGroup: JSON.stringify(value)
        }

        return (string) $value; // FormField: String(value), FormData stringifies numbers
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
