<?php

namespace Alexwenzel\DependencyContainer\Tests\Fixtures;

use Alexwenzel\DependencyContainer\Http\Requests\ActionRequest;

/**
 * The plugin's ActionRequest with a fixed action, so validateFields() runs without Nova's routes.
 */
class TestActionRequest extends ActionRequest
{
    public $testAction;

    public function action()
    {
        return $this->testAction;
    }
}
