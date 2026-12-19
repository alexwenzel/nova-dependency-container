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

    /**
     * Nova 4 registers its controllers as invokable, so the route's action name is the bare class name. The routes that look a field
     * up by its attribute (options of a BelongsTo, deleting a file, Trix attachments) must find the
     * children of a container, also while it is hidden: on the create form there is no model and the
     * request carries no dependency values (alexwenzel/nova-components#53, #74, #75).
     *
     * @dataProvider lookupRoutes
     */
    public function test_lookup_routes_find_the_children_of_a_hidden_container_on_create($action)
    {
        $this->route($action);

        $fields = $this->availableFields(['editing' => 'true', 'editMode' => 'create']);

        $this->assertSame(['type', '', 'child'], $this->attributes($fields));
    }

    /**
     * @dataProvider lookupRoutes
     */
    public function test_lookup_routes_find_the_children_of_a_hidden_container_on_update($action)
    {
        $this->route($action);

        $fields = $this->availableFields(['type' => 'b', 'editing' => 'true', 'editMode' => 'update'], 'GET');

        $this->assertSame(['type', '', 'child'], $this->attributes($fields));
    }

    public static function lookupRoutes()
    {
        $nova = 'Laravel\Nova\Http\Controllers\\';

        return [
            // an invokable controller's action name is the bare class (also checked with the suffix)
            'associatable options' => [$nova.'AssociatableController'],
            'associatable options, suffix' => [$nova.'AssociatableController@__invoke'],
            'delete a file' => [$nova.'FieldDestroyController'],
            'delete a file, suffix' => [$nova.'FieldDestroyController@__invoke'],
            'Trix attachment upload' => [$nova.'FieldAttachmentController@store'],
            'Trix attachment removal' => [$nova.'FieldAttachmentController@destroyAttachment'],
        ];
    }

    /**
     * The routes that save a resource or send the form's fields to the browser must not get the children
     * next to the container: they fill and validate through the container, and the form would show
     * every child twice.
     *
     * @dataProvider formRoutes
     */
    public function test_routes_that_save_or_render_the_form_do_not_extract_the_children($action)
    {
        $this->route($action);

        $fields = $this->availableFields(['type' => 'b', 'editing' => 'true', 'editMode' => 'create']);

        $this->assertSame(['type', ''], $this->attributes($fields));
    }

    public static function formRoutes()
    {
        $nova = 'Laravel\Nova\Http\Controllers\\';

        return [
            'store' => [$nova.'ResourceStoreController'],
            'store, suffix' => [$nova.'ResourceStoreController@__invoke'],
            'update' => [$nova.'ResourceUpdateController'],
            'creation fields' => [$nova.'CreationFieldController'],
            'update fields' => [$nova.'UpdateFieldController'],
            'a controller of another package' => ['App\\Http\\Controllers\\AssociatableController'],
        ];
    }

    public function test_a_request_without_a_route_action_adds_no_children()
    {
        $this->route(null);

        $fields = $this->availableFields(['type' => 'a']);

        $this->assertSame(['type', ''], $this->attributes($fields));
    }

    private function route($action)
    {
        Route::shouldReceive('currentRouteAction')->andReturn($action);
    }

    private function availableFields(array $input, $method = 'POST')
    {
        $request = NovaRequest::create('/', $method, $input);

        return (new PostResource(new Post()))->availableFields($request)->values()->all();
    }

    private function attributes(array $fields)
    {
        return array_map(function ($field) {
            return $field->attribute;
        }, $fields);
    }
}
