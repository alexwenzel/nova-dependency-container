<?php

namespace Alexwenzel\DependencyContainer\Tests;

use Alexwenzel\DependencyContainer\DependencyContainer;
use Laravel\Nova\Fields\Text;
use Laravel\Nova\Http\Requests\NovaRequest;

/**
 * Rules of the container's child fields: a hidden container (dependencies not satisfied) contributes
 * no rules, a visible one contributes the rules of its children, nested containers included.
 */
class RulesTest extends TestCase
{
    public function test_hidden_container_has_no_rules()
    {
        $container = $this->container();
        $request = $this->request(['type' => 'b']);

        $this->assertSame(['' => []], $container->getRules($request));
        $this->assertSame(['' => []], $container->getCreationRules($request));
        $this->assertSame(['' => []], $container->getUpdateRules($request));
    }

    public function test_visible_container_has_the_rules_of_its_children()
    {
        $container = $this->container();
        $request = $this->request(['type' => 'a']);

        $this->assertSame(['child' => ['required']], $container->getRules($request));
    }

    public function test_creation_and_update_rules_contain_the_general_rules_twice()
    {
        $container = $this->container();
        $request = $this->request(['type' => 'a']);

        // current behaviour: getCreationRules/getUpdateRules merge getRules() with the children's
        // creation/update rules, which already include the general rules
        $this->assertSame(['child' => ['required', 'required', 'min:3']], $container->getCreationRules($request));
        $this->assertSame(['child' => ['required', 'required', 'max:9']], $container->getUpdateRules($request));
    }

    public function test_nested_container_rules_follow_the_inner_dependencies()
    {
        $container = DependencyContainer::make([
            Text::make('Outer child')->rules('required'),
            DependencyContainer::make([
                Text::make('Inner child')->rules('required', 'email'),
            ])->dependsOn('kind', 'mail'),
        ])->dependsOn('type', 'a');

        $this->assertSame(
            ['outer_child' => ['required'], 'inner_child' => ['required', 'email']],
            $container->getRules($this->request(['type' => 'a', 'kind' => 'mail']))
        );

        $this->assertSame(
            ['outer_child' => ['required']],
            $container->getRules($this->request(['type' => 'a', 'kind' => 'other']))
        );

        // outer hidden: nothing, whatever the inner container says
        $this->assertSame(
            ['' => []],
            $container->getRules($this->request(['type' => 'b', 'kind' => 'mail']))
        );
    }

    public function test_nested_container_creation_rules()
    {
        $container = DependencyContainer::make([
            DependencyContainer::make([
                Text::make('Inner child')->rules('required')->creationRules('email'),
            ])->dependsOn('kind', 'mail'),
        ])->dependsOn('type', 'a');

        $this->assertSame(
            ['inner_child' => ['required', 'required', 'required', 'email']],
            $container->getCreationRules($this->request(['type' => 'a', 'kind' => 'mail']))
        );

        // inner hidden: its empty rule set is simplified away completely
        $this->assertSame(
            [],
            $container->getCreationRules($this->request(['type' => 'a', 'kind' => 'other']))
        );
    }

    private function container()
    {
        return DependencyContainer::make([
            Text::make('Child')->rules('required')->creationRules('min:3')->updateRules('max:9'),
        ])->dependsOn('type', 'a');
    }

    private function request(array $input)
    {
        return NovaRequest::create('/', 'POST', $input);
    }
}
