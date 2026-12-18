<?php

namespace Alexwenzel\DependencyContainer\Tests\Fixtures;

use Alexwenzel\DependencyContainer\DependencyContainer;
use Alexwenzel\DependencyContainer\HasDependencies;
use Laravel\Nova\Fields\Text;
use Laravel\Nova\Http\Requests\NovaRequest;
use Laravel\Nova\Resource;

class PostResource extends Resource
{
    use HasDependencies;

    public static $model = Post::class;

    public function fields(NovaRequest $request)
    {
        return [
            Text::make('Type'),
            DependencyContainer::make([
                Text::make('Child')->rules('required'),
            ])->dependsOn('type', 'a'),
        ];
    }
}
