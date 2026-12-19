<?php

namespace Alexwenzel\DependencyContainer\Tests;

use Alexwenzel\DependencyContainer\Tests\Fixtures\PublishPost;
use Alexwenzel\DependencyContainer\Tests\Fixtures\TestActionRequest;
use Illuminate\Validation\ValidationException;
use Laravel\Nova\Http\Requests\NovaRequest;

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

    /**
     * Nova's own ActionRequest calls `$action->validateFields($request)`, which the trait overrides. The plugin's
     * ActionRequest does not, but a request that is not swapped (another Nova version, a custom controller)
     * reaches the trait, so it must validate like the plugin's request does (alexwenzel/nova-components#54).
     */
    public function test_action_has_dependencies_validates_children_of_a_satisfied_container()
    {
        try {
            (new PublishPost())->validateFields($this->actionRequest(['type' => 'a', 'child' => null]));
            $this->fail('ValidationException expected');
        } catch (ValidationException $e) {
            $this->assertSame(['child'], array_keys($e->errors()));
        }
    }

    public function test_action_has_dependencies_passes_a_filled_child_and_returns_the_validated_input()
    {
        $validated = (new PublishPost())->validateFields($this->actionRequest(['type' => 'a', 'child' => 'x']));

        // the plain field `type` has an (empty) rule entry, so Laravel returns it as well
        $this->assertSame(['type' => 'a', 'child' => 'x'], $validated);
    }

    public function test_action_has_dependencies_ignores_children_of_a_hidden_container()
    {
        $validated = (new PublishPost())->validateFields($this->actionRequest(['type' => 'b']));

        // the hidden container's child is not validated and not returned
        $this->assertSame(['type' => 'b'], $validated);
    }

    public function test_action_has_dependencies_does_not_keep_children_between_validations()
    {
        $action = new PublishPost();

        // the first request shows the container, the second hides it: its child must not be validated again
        $action->validateFields($this->actionRequest(['type' => 'a', 'child' => 'x']));
        // (an empty input arrives as null, so a child that is validated again would fail "required")
        $validated = $action->validateFields($this->actionRequest(['type' => 'b', 'child' => null]));

        $this->assertSame(['type' => 'b'], $validated);
    }

    public function test_action_has_dependencies_runs_after_validation()
    {
        $action = new class extends PublishPost {
            public $afterValidation = 0;

            protected function afterValidation(NovaRequest $request, $validator)
            {
                $this->afterValidation++;
            }
        };

        $action->validateFields($this->actionRequest(['type' => 'a', 'child' => 'x']));

        $this->assertSame(1, $action->afterValidation);
    }

    private function actionRequest(array $input)
    {
        $request = TestActionRequest::create('/', 'POST', $input);
        $request->setContainer($this->app);
        $request->testAction = new PublishPost();

        return $request;
    }
}
