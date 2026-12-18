<?php

namespace Alexwenzel\DependencyContainer\Tests;

use Alexwenzel\DependencyContainer\Tests\Fixtures\PublishPost;
use Alexwenzel\DependencyContainer\Tests\Fixtures\TestActionRequest;
use Illuminate\Validation\ValidationException;
use Laravel\Nova\Http\Requests\ActionRequest as NovaActionRequest;

/**
 * Validation of action fields. The plugin's ActionController swaps Nova's ActionRequest for
 * Http\Requests\ActionRequest when the action uses ActionHasDependencies.
 */
class ActionValidationTest extends TestCase
{
    public function test_action_request_validates_children_of_a_satisfied_container()
    {
        // Nova's action modal sends every field; an empty input arrives as null
        try {
            $this->actionRequest(['type' => 'a', 'child' => null])->validateFields();
            $this->fail('ValidationException expected');
        } catch (ValidationException $e) {
            $this->assertSame(['child'], array_keys($e->errors()));
        }
    }

    public function test_action_request_does_not_require_a_child_missing_from_the_request()
    {
        // current behaviour: extractChildFields() appends "sometimes:required:child" to the child's
        // rules, which Laravel reads as "sometimes", so "required" only applies if the key is sent
        $this->actionRequest(['type' => 'a'])->validateFields();

        $this->addToAssertionCount(1);
    }

    public function test_action_request_passes_when_the_child_is_filled()
    {
        $this->actionRequest(['type' => 'a', 'child' => 'x'])->validateFields();

        $this->addToAssertionCount(1);
    }

    public function test_action_request_ignores_children_of_a_hidden_container()
    {
        $this->actionRequest(['type' => 'b'])->validateFields();

        $this->addToAssertionCount(1);
    }

    public function test_action_has_dependencies_validate_fields_currently_fails_on_nova_4()
    {
        // current behaviour: ActionHasDependencies::fieldsForValidation() calls $this->fields()
        // without the request, which Nova 4 actions require (and it would return nothing anyway).
        // Nova's flow does not reach it: the plugin's ActionRequest::validateFields() is used instead.
        $this->expectException(\ArgumentCountError::class);

        (new PublishPost())->validateFields(NovaActionRequest::create('/', 'POST', ['type' => 'a']));
    }

    private function actionRequest(array $input)
    {
        $request = TestActionRequest::create('/', 'POST', $input);
        $request->setContainer($this->app);
        $request->testAction = new PublishPost();

        return $request;
    }
}
