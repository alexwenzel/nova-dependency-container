<?php

namespace Alexwenzel\DependencyContainer\Tests;

use Alexwenzel\DependencyContainer\DependencyContainer;
use Alexwenzel\DependencyContainer\Tests\Fixtures\Post;
use Alexwenzel\DependencyContainer\Tests\Fixtures\PostResource;
use Illuminate\Support\Facades\Route;
use Laravel\Nova\Http\Requests\NovaRequest;

/**
 * HasDependencies::availableFields() adds the child fields of a container to the resource's fields,
 * so Nova validates and fills them, but only on routes that need them.
 */
class HasDependenciesTest extends TestCase
{
    private const STORE = 'Laravel\Nova\Http\Controllers\ResourceStoreController@handle';

    public function test_create_request_adds_the_children_of_a_satisfied_container()
    {
        $this->route(self::STORE);

        $fields = $this->availableFields(['type' => 'a', 'editing' => 'true', 'editMode' => 'create']);

        $this->assertSame(['type', '', 'child'], $this->attributes($fields));
        // current behaviour: extracted children get an extra rule appended
        $this->assertSame(['required', 'sometimes:required:child'], $fields[2]->rules);
    }

    public function test_create_request_skips_the_children_of_a_hidden_container()
    {
        $this->route(self::STORE);

        $fields = $this->availableFields(['type' => 'b', 'editing' => 'true', 'editMode' => 'create']);

        $this->assertSame(['type', ''], $this->attributes($fields));
        $this->assertInstanceOf(DependencyContainer::class, $fields[1]);
    }

    public function test_other_requests_on_such_a_route_add_the_children_even_if_hidden()
    {
        $this->route('Laravel\Nova\Http\Controllers\FieldDestroyController@handle');

        // no create/update editing flags: extractableRequest() is true
        $fields = $this->availableFields(['type' => 'b']);

        $this->assertSame(['type', '', 'child'], $this->attributes($fields));
    }

    public function test_routes_that_do_not_need_children_get_only_the_container()
    {
        $this->route('Laravel\Nova\Http\Controllers\CreationFieldController@index');

        $fields = $this->availableFields(['type' => 'a', 'editing' => 'true', 'editMode' => 'create']);

        $this->assertSame(['type', ''], $this->attributes($fields));
    }

    private function route($action)
    {
        Route::shouldReceive('currentRouteAction')->andReturn($action);
    }

    private function availableFields(array $input)
    {
        $request = NovaRequest::create('/', 'POST', $input);

        return (new PostResource(new Post()))->availableFields($request)->values()->all();
    }

    private function attributes(array $fields)
    {
        return array_map(function ($field) {
            return $field->attribute;
        }, $fields);
    }
}
