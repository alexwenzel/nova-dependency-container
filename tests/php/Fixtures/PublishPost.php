<?php

namespace Alexwenzel\DependencyContainer\Tests\Fixtures;

use Alexwenzel\DependencyContainer\ActionHasDependencies;
use Alexwenzel\DependencyContainer\DependencyContainer;
use Laravel\Nova\Actions\Action;
use Laravel\Nova\Fields\Text;
use Laravel\Nova\Http\Requests\NovaRequest;

class PublishPost extends Action
{
    use ActionHasDependencies;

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
