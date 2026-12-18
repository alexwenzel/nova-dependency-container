<?php

namespace Alexwenzel\DependencyContainer\Tests;

use Alexwenzel\DependencyContainer\DependencyContainer;
use Laravel\Nova\Fields\Text;

class SerializationTest extends TestCase
{
    public function test_json_contains_component_fields_and_dependencies()
    {
        $container = DependencyContainer::make([
            Text::make('Child'),
        ])->dependsOn('type', 'a')->dependsOnNotEmpty('user.id');

        $json = json_decode(json_encode($container), true);

        $this->assertSame('dependency-container', $json['component']);
        $this->assertCount(1, $json['fields']);
        $this->assertSame('child', $json['fields'][0]['attribute']);
        $this->assertSame('text-field', $json['fields'][0]['component']);
        $this->assertSame([
            ['field' => 'type', 'property' => 'type', 'value' => 'a'],
            ['field' => 'user', 'property' => 'id', 'value' => null, 'notEmpty' => true],
        ], $json['dependencies']);
    }

    public function test_container_without_dependencies()
    {
        $json = json_decode(json_encode(DependencyContainer::make([])), true);

        $this->assertSame([], $json['fields']);
        $this->assertSame([], $json['dependencies']);
        $this->assertSame('', $json['attribute']);
    }

    public function test_every_operator_adds_one_dependency_with_value_null_unless_given()
    {
        $container = DependencyContainer::make([])
            ->dependsOn('a', 1)
            ->dependsOnNot('b', 2)
            ->dependsOnEmpty('c')
            ->dependsOnNotEmpty('d')
            ->dependsOnNullOrZero('e')
            ->dependsOnIn('f', [1, 2])
            ->dependsOnNotIn('g', [3]);

        $this->assertSame([
            ['field' => 'a', 'property' => 'a', 'value' => 1],
            ['field' => 'b', 'property' => 'b', 'value' => null, 'not' => 2],
            ['field' => 'c', 'property' => 'c', 'value' => null, 'empty' => true],
            ['field' => 'd', 'property' => 'd', 'value' => null, 'notEmpty' => true],
            ['field' => 'e', 'property' => 'e', 'value' => null, 'nullOrZero' => true],
            ['field' => 'f', 'property' => 'f', 'value' => null, 'in' => [1, 2]],
            ['field' => 'g', 'property' => 'g', 'value' => null, 'notin' => [3]],
        ], $container->jsonSerialize()['dependencies']);
    }
}
