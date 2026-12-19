<?php

namespace Alexwenzel\DependencyContainer\Tests;

use Alexwenzel\DependencyContainer\DependencyContainer;
use Alexwenzel\DependencyContainer\Tests\Fixtures\Post;
use Illuminate\Database\Eloquent\Model;
use Laravel\Nova\Http\Requests\NovaRequest;

/**
 * Server-side details of the dependency semantics (alexwenzel/nova-components#38) that the shared
 * operator table does not cover: BackedEnum values, MorphTo on the detail page, array resources and
 * objects with __toString.
 */
class DependencySemanticsTest extends TestCase
{
    public function test_backed_enum_values_compare_by_their_value()
    {
        if (PHP_VERSION_ID < 80100) {
            $this->markTestSkipped('Enums need PHP 8.1.');
        }

        // defined at runtime, so the file still parses on PHP 8.0
        if (!enum_exists('DependencyContainerTestStatus')) {
            eval("enum DependencyContainerTestStatus: string { case Draft = 'draft'; case Done = 'done'; }");
            eval("enum DependencyContainerTestLevel: int { case Low = 0; case High = 1; }");
        }
        $draft = constant('DependencyContainerTestStatus::Draft');
        $done = constant('DependencyContainerTestStatus::Done');
        $low = constant('DependencyContainerTestLevel::Low');

        $container = DependencyContainer::make([])->dependsOn('status', $draft);
        $this->assertTrue($container->areDependenciesSatisfied(NovaRequest::create('/', 'POST', ['status' => 'draft'])));
        $this->assertFalse($container->areDependenciesSatisfied(NovaRequest::create('/', 'POST', ['status' => 'done'])));
        $this->assertTrue($this->shownOnDetail($container, ['status' => 'draft']));

        // an int-backed case 0 is a value, not empty
        $container = DependencyContainer::make([])->dependsOn('level', $low);
        $this->assertTrue($container->areDependenciesSatisfied(NovaRequest::create('/', 'POST', ['level' => '0'])));
        $this->assertFalse($container->areDependenciesSatisfied(NovaRequest::create('/', 'POST', [])));

        // enums in lists, and an enum on the model side (cast attribute)
        $container = DependencyContainer::make([])->dependsOnIn('status', [$draft, $done]);
        $this->assertTrue($container->areDependenciesSatisfied(NovaRequest::create('/', 'POST', ['status' => 'done'])));
        $post = new Post();
        $post->setRawAttributes(['status' => $done]);
        $container->resolveForDisplay($post);
        $this->assertTrue($container->meta['dependencies'][0]['satisfied']);
    }

    public function test_morph_to_matches_the_class_basename_on_the_detail_page()
    {
        $container = DependencyContainer::make([])->dependsOn('commentable', 'Post');

        $this->assertTrue($this->shownOnDetail($container, ['commentable_type' => 'App\\Models\\Post', 'commentable_id' => 1]));
        $this->assertFalse($this->shownOnDetail($container, ['commentable_type' => 'App\\Models\\Video', 'commentable_id' => 1]));
    }

    /**
     * `dependsOn('user.id', 2)` (readme, BelongsTo dependency): the form sends the id under the field's
     * attribute (`user`), so the validation reads that key, not the property (alexwenzel/nova-components#83).
     */
    public function test_dot_notation_validation_reads_the_field_the_form_sends()
    {
        $container = DependencyContainer::make([])->dependsOn('user.id', 2);

        $this->assertTrue($container->areDependenciesSatisfied(NovaRequest::create('/', 'POST', ['user' => '2'])));
        $this->assertFalse($container->areDependenciesSatisfied(NovaRequest::create('/', 'POST', ['user' => '1'])));
        // the property name is no input of the form: an unrelated `id` input must not decide
        $this->assertFalse($container->areDependenciesSatisfied(NovaRequest::create('/', 'POST', ['id' => '2'])));
    }

    public function test_dot_notation_on_the_detail_page_reads_the_property_of_the_related_resource()
    {
        $container = DependencyContainer::make([])->dependsOn('user.id', 2);

        // the record's own id is 5, its user's id 2
        $post = new Post(['id' => 5]);
        $post->setRelation('user', new Post(['id' => 2]));
        $container->resolveForDisplay($post);
        $this->assertTrue($container->meta['dependencies'][0]['satisfied']);

        // the record's own id matches, the user's does not
        $post = new Post(['id' => 2]);
        $post->setRelation('user', new Post(['id' => 1]));
        $container->resolveForDisplay($post);
        $this->assertFalse($container->meta['dependencies'][0]['satisfied']);

        // no user
        $post = new Post(['id' => 2]);
        $post->setRelation('user', null);
        $container->resolveForDisplay($post);
        $this->assertFalse($container->meta['dependencies'][0]['satisfied']);

        // array resource
        $container->resolveForDisplay(['id' => 5, 'user' => ['id' => 2]]);
        $this->assertTrue($container->meta['dependencies'][0]['satisfied']);
    }

    public function test_dot_notation_on_the_detail_page_does_not_lazy_load_the_relation()
    {
        // a record with a user_id and a belongsTo relation, but no loaded relation and no database
        $post = new class(['id' => 9, 'user_id' => 2]) extends Post {
            public function user()
            {
                return $this->belongsTo(Post::class, 'user_id');
            }
        };

        Model::preventLazyLoading();

        try {
            $container = DependencyContainer::make([])->dependsOn('user.id', 2);
            $container->resolveForDisplay($post);
            $this->assertTrue($container->meta['dependencies'][0]['satisfied']);

            $container = DependencyContainer::make([])->dependsOn('user.id', 3);
            $container->resolveForDisplay($post);
            $this->assertFalse($container->meta['dependencies'][0]['satisfied']);
        } finally {
            Model::preventLazyLoading(false);
        }
    }

    public function test_dot_notation_works_with_the_other_operators()
    {
        $container = DependencyContainer::make([])->dependsOnIn('user.id', [2, 3])->dependsOnNotEmpty('user.id');

        $this->assertTrue($container->areDependenciesSatisfied(NovaRequest::create('/', 'POST', ['user' => '3'])));
        $this->assertFalse($container->areDependenciesSatisfied(NovaRequest::create('/', 'POST', ['user' => ''])));

        $post = new Post(['id' => 9]);
        $post->setRelation('user', new Post(['id' => 3]));
        $container->resolveForDisplay($post);
        $this->assertSame([true, true], array_column($container->meta['dependencies'], 'satisfied'));
    }

    public function test_array_resource_reads_the_array_key()
    {
        $container = DependencyContainer::make([])->dependsOn('type', 'a')->dependsOnNotEmpty('name');

        $container->resolveForDisplay(['type' => 'a', 'name' => 'x']);
        $this->assertSame([true, true], array_column($container->meta['dependencies'], 'satisfied'));

        $container->resolveForDisplay(['type' => 'a']);
        $this->assertSame([true, false], array_column($container->meta['dependencies'], 'satisfied'));
    }

    public function test_whitespace_is_trimmed_without_the_trim_strings_middleware()
    {
        $request = NovaRequest::create('/', 'POST', ['type' => ' a ', 'name' => '   ']);

        $this->assertTrue(DependencyContainer::make([])->dependsOn('type', 'a')->areDependenciesSatisfied($request));
        $this->assertTrue(DependencyContainer::make([])->dependsOnEmpty('name')->areDependenciesSatisfied($request));
    }

    public function test_objects_with_to_string_compare_by_their_string()
    {
        $value = new class {
            public function __toString()
            {
                return '2026-12-18';
            }
        };

        $this->assertTrue($this->shownOnDetail(DependencyContainer::make([])->dependsOn('date', '2026-12-18'), ['date' => $value]));
    }

    public function test_an_empty_array_attribute_on_the_model_is_empty()
    {
        $post = new Post();
        $post->setRawAttributes(['tags' => json_encode([])]);
        $post->mergeCasts(['tags' => 'array']);

        $container = DependencyContainer::make([])->dependsOnEmpty('tags')->dependsOnNullOrZero('tags');
        $container->resolveForDisplay($post);
        $this->assertSame([true, true], array_column($container->meta['dependencies'], 'satisfied'));

        $post->setRawAttributes(['tags' => json_encode(['a'])]);
        $container->resolveForDisplay($post);
        $this->assertSame([false, false], array_column($container->meta['dependencies'], 'satisfied'));
    }

    public function test_decimal_casts_compare_numerically_on_the_detail_page()
    {
        $post = new Post();
        $post->setRawAttributes(['price' => '10']);
        $post->mergeCasts(['price' => 'decimal:2']);

        $container = DependencyContainer::make([])->dependsOn('price', 10)->dependsOnIn('price', [5, 10]);
        $container->resolveForDisplay($post);
        $this->assertSame([true, true], array_column($container->meta['dependencies'], 'satisfied'));
    }

    private function shownOnDetail(DependencyContainer $container, array $attributes)
    {
        $post = new Post();
        $post->setRawAttributes($attributes);
        $container->resolveForDisplay($post);

        foreach ($container->meta['dependencies'] as $dependency) {
            if (!$dependency['satisfied']) {
                return false;
            }
        }

        return count($container->meta['dependencies']) > 0;
    }
}
