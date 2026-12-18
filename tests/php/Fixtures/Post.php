<?php

namespace Alexwenzel\DependencyContainer\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;

/**
 * Model without a table: tests only set attributes in memory.
 */
class Post extends Model
{
    protected $guarded = [];
}
