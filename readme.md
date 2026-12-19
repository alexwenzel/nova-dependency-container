# Nova Dependency Container

Show, hide and validate groups of Laravel Nova fields depending on the value of other fields.

Project page: [w3entwickler.de/software/nova-dependency-container](https://w3entwickler.de/software/nova-dependency-container)

[![Latest Version on Packagist](https://img.shields.io/packagist/v/alexwenzel/nova-dependency-container.svg)](https://packagist.org/packages/alexwenzel/nova-dependency-container)
[![Total Downloads](https://img.shields.io/packagist/dt/alexwenzel/nova-dependency-container.svg)](https://packagist.org/packages/alexwenzel/nova-dependency-container)
[![License](https://img.shields.io/packagist/l/alexwenzel/nova-dependency-container.svg)](LICENSE.md)
[![CI](https://github.com/alexwenzel/nova-dependency-container/actions/workflows/ci.yml/badge.svg?branch=develop)](https://github.com/alexwenzel/nova-dependency-container/actions/workflows/ci.yml)

![Demo](https://raw.githubusercontent.com/alexwenzel/nova-dependency-container/master/docs/demo.gif)

## What it does

Real forms branch: a "Company" customer needs a VAT number, a "Private" customer does not; a discount needs an amount only when it is switched on. Nova shows every field all the time. This package adds a `DependencyContainer` field that groups fields and shows them only while a condition on another field is met, for example `->dependsOn('customer_type', 'company')`.

**How it works:** the container decides in the browser whether it is visible and updates as soon as the other field changes. On save, the server applies the validation rules of the fields inside a container only if its dependencies are met, so a hidden required field does not block the form, and values of hidden fields are not submitted.

Features:

- working form validation inside unlimited nested containers
- support of ebess/advanced-nova-media-library
- works in resource forms and in action modals
- relation fields as source: `BelongsTo`, `MorphTo` and pivot fields of `BelongsToMany`

This plugin is based on [epartment/nova-dependency-container](https://github.com/epartment/nova-dependency-container). For the supported versions see [Compatibility](#compatibility).

## Contents

- [Compatibility](#compatibility)
- [Installation](#installation)
- [Quickstart](#quickstart)
- [Available dependencies](#available-dependencies)
- [Validation](#validation)
- [Actions](#actions)
- [Recipes](#recipes)
- [BelongsTo dependency](#belongsto-dependency)
- [BelongsToMany dependency](#belongstomany-dependency)
- [MorphTo dependency](#morphto-dependency)
- [Workaround for index or details page](#workaround-for-index-or-details-page)
- [Known limitations](#known-limitations)
- [Contributing](#contributing)
- [License](#license)

## Compatibility

| | Tested in CI | Declared in `composer.json` |
| --- | --- | --- |
| PHP | 8.0, 8.1, 8.2, 8.3, 8.4 | ^8.0 |
| Laravel | 8, 9, 10, 11 | 8 to 13 |
| Laravel Nova | 4 (4.35.3) | ^4.0 \| ^5.0 |

Every push is tested against PHP 8.0 to 8.4 with Laravel 8 to 11 and Nova 4, plus browser tests in a real Nova 4 app. Laravel 12 and 13 and Nova 5 are allowed by `composer.json` but are **not covered by the test suite** (Laravel 12 and 13 need Nova 5).

## Installation

The package can be installed through Composer.

```bash
composer require alexwenzel/nova-dependency-container
```

The field registers its JavaScript with Nova automatically through its service provider. There is nothing to publish or build.

## Quickstart

1. Add the `Alexwenzel\DependencyContainer\HasDependencies` trait to your Nova Resource.
2. Add the `Alexwenzel\DependencyContainer\DependencyContainer` to your Nova Resource `fields()` method.
3. Add the `Alexwenzel\DependencyContainer\ActionHasDependencies` trait to your Nova Actions that you wish to use
   dependencies on.

```php
use Alexwenzel\DependencyContainer\DependencyContainer;
use Alexwenzel\DependencyContainer\HasDependencies;
use Laravel\Nova\Fields\Select;
use Laravel\Nova\Fields\Text;
use Laravel\Nova\Http\Requests\NovaRequest;

class Page extends Resource
{
    use HasDependencies;

    public function fields(NovaRequest $request)
    {
        return [
            Select::make('Name format', 'name_format')->options([
                0 => 'First Name',
                1 => 'First Name / Last Name',
                2 => 'Full Name'
            ])->displayUsingLabels(),

            DependencyContainer::make([
                Text::make('First Name', 'first_name')
            ])->dependsOn('name_format', 0),
        ];
    }
}
```

"First Name" appears as soon as "First Name" is selected as name format, and disappears again for any other choice.

## Available dependencies

The package supports these kinds of dependencies:

1. `->dependsOn('field', 'value')`
2. `->dependsOnNot('field', 'value')`
3. `->dependsOnEmpty('field')`
4. `->dependsOnNotEmpty('field')`
5. `->dependsOnNullOrZero('field')`
6. `->dependsOnIn('field', [array])`
7. `->dependsOnNotIn('field', [array])`

| Method | The container is visible while the field … |
| --- | --- |
| `dependsOn('field', $value)` | equals `$value` (an empty `$value` such as `null` matches only an empty field) |
| `dependsOnNot('field', $value)` | is anything but `$value` (an empty field counts as "not `$value`", unless `$value` itself is empty such as `null`) |
| `dependsOnEmpty('field')` | is empty |
| `dependsOnNotEmpty('field')` | has a value |
| `dependsOnNullOrZero('field')` | is empty, `0`, `'0'` or `false` |
| `dependsOnIn('field', [...])` | has a value that equals one of the listed values |
| `dependsOnNotIn('field', [...])` | equals none of the listed values (an empty field counts as "not listed") |

`'field'` is the attribute of the field to watch. For relation fields use dot notation, `'relation.property'`, see [BelongsTo dependency](#belongsto-dependency).

The form, server-side validation and the detail page evaluate dependencies with the same rules:

- **Empty** means not set, `null`, a string that is empty after trimming (`''`, `'  '`), or an empty array (`[]`, also the `'[]'` an empty multi-select submits). `0`, `'0'` and `false` are values, not empty.
- **Comparison:** both sides are normalized: `true` becomes `'1'`, `false` becomes `'0'`, numbers become their string, strings are trimmed, a backed enum becomes its value. If both are numeric (decimal or exponent notation), they are compared as numbers, otherwise strictly as strings. So `1`, `'1'`, `'1.0'` and `true` are equal, as are `10`, `'10.00'` and `'1e1'`, and `'a'` and `' a '`, while `0` does not equal an empty field. `dependsOnNullOrZero` accepts any numeric zero (`0`, `'0'`, `'0.0'`). This also applies to the lists of `dependsOnIn` and `dependsOnNotIn`, so `[1, 2]` matches the string `'1'` a form submits.

One consequence to keep in mind:

- An unchecked `Boolean` field holds `false` (`'0'` when submitted), which is a value. Use `dependsOn('flag', true)` or `dependsOn('flag', false)` for checkboxes, not `dependsOnEmpty` / `dependsOnNotEmpty`.
- The detail page compares the **stored** value. A `Boolean` with custom values (`->values('yes', 'no')`) stores `'yes'`/`'no'`, so `dependsOn('flag', true)` works in the form but not on the detail page; depend on the stored value there (e.g. `dependsOn('flag', 'yes')` in a container shown only on detail).

These dependencies can be combined by chaining the methods on the `DependencyContainer` field:

```php
DependencyContainer::make([
  // dependency fields
])
->dependsOn('field1', 'value1')
->dependsOnNotEmpty('field2')
->dependsOn('field3', 'value3')
```

Chained dependencies must **all** be met: the container is shown, and its validation rules apply, only while every dependency is satisfied.

The fields used as dependencies can be of any Laravel Nova field type. Currently only two relation field types are
supported, `BelongsTo` and `MorphTo`.

Here is an example using a checkbox:

![Demo](https://raw.githubusercontent.com/alexwenzel/nova-dependency-container/master/docs/demo-2.gif)

## Validation

Put validation rules on the fields inside the container as usual. They apply only while the container's dependencies are met:

```php
Select::make('Delivery', 'delivery')->options([
    'pickup' => 'Pickup',
    'shipping' => 'Shipping',
]),

DependencyContainer::make([
    Text::make('Street', 'street')->rules('required'),
    Text::make('City', 'city')->rules('required', 'max:100'),
])->dependsOn('delivery', 'shipping'),
```

With "Pickup" the form saves without a street; with "Shipping" both fields are required. This also works for [nested containers](#nested-containers).

## Actions

Containers also work in the modal of a Nova action. Add the `ActionHasDependencies` trait to the action:

```php
use Alexwenzel\DependencyContainer\ActionHasDependencies;
use Alexwenzel\DependencyContainer\DependencyContainer;
use Laravel\Nova\Actions\Action;
use Laravel\Nova\Fields\Select;
use Laravel\Nova\Fields\Text;
use Laravel\Nova\Http\Requests\NovaRequest;

class SetInsuranceStatus extends Action
{
    use ActionHasDependencies;

    public function fields(NovaRequest $request)
    {
        return [
            Select::make('Status', 'status')->options([
                'no_insurance' => 'No insurance',
                'in_progress' => 'In progress',
                'rejected' => 'Rejected',
                'done' => 'Done',
            ]),

            DependencyContainer::make([
                Text::make('Note', 'note')->rules('required'),
            ])->dependsOnNotIn('status', ['no_insurance', 'in_progress', 'rejected']),
        ];
    }
}
```

The note is required only for "Done". While the container is hidden, `$fields->note` is empty in `handle()`.

## Recipes

### Show fields when a checkbox is ticked

```php
Boolean::make('Discount', 'has_discount'),

DependencyContainer::make([
    Number::make('Discount in percent', 'discount_percent')->rules('required'),
])->dependsOn('has_discount', true),
```

### Show fields for several values

```php
Select::make('Status', 'status')->options([
    'draft' => 'Draft',
    'shipped' => 'Shipped',
    'delivered' => 'Delivered',
]),

DependencyContainer::make([
    Text::make('Tracking number', 'tracking_number'),
])->dependsOnIn('status', ['shipped', 'delivered']),
```

### Hide fields for some values

```php
DependencyContainer::make([
    Textarea::make('Internal note', 'internal_note'),
])->dependsOnNot('visibility', 'public'),

DependencyContainer::make([
    Text::make('Reason', 'reason'),
])->dependsOnNotIn('status', ['draft', 'archived']),
```

### Show fields while another field is empty or filled

```php
Text::make('Coupon code', 'coupon_code'),

DependencyContainer::make([
    Text::make('Why no coupon?', 'no_coupon_reason'),
])->dependsOnEmpty('coupon_code'),

DependencyContainer::make([
    Date::make('Coupon valid until', 'coupon_valid_until'),
])->dependsOnNotEmpty('coupon_code'),
```

### Show fields for zero or nothing

```php
Number::make('Price', 'price'),

DependencyContainer::make([
    Text::make('Why is it free?', 'free_reason'),
])->dependsOnNullOrZero('price'),
```

### Nested containers

A container can hold another container. The inner one is visible only while the outer one is visible and its own condition is met:

```php
Select::make('Level 1 selection', 'level_1')->options([0 => 'none', 1 => 'show level 2']),

DependencyContainer::make([
    Text::make('Level 2 text', 'level_2_text'),

    Select::make('Level 2 selection', 'level_2')->options([0 => 'none', 2 => 'show level 3']),

    DependencyContainer::make([
        Text::make('Level 3 text', 'level_3_text')->rules('required'),
    ])->dependsOn('level_2', 2),
])->dependsOn('level_1', 1),
```

The `required` rule of "Level 3 text" applies only while both containers are visible.

### Depend on a related resource

```php
BelongsTo::make('User'),

DependencyContainer::make([
    Text::make('Admin note', 'admin_note'),
])->dependsOn('user.id', 1),
```

See [BelongsTo dependency](#belongsto-dependency) for the dot notation.

### Show the values on index and detail pages

See [Workaround for index or details page](#workaround-for-index-or-details-page).

## BelongsTo dependency

If we follow the example of a *Post model belongsTo a User model*, taken from Novas
documentation [BelongsTo](https://nova.laravel.com/docs/v4/resources/relationships#belongsto), the dependency
setup has the following construction.

We use the singular form of the `belongsTo` resource in lower case, in this example `Post` becomes `post`. Then we
define in dot notation, the property of the resource we want to depend on. In this example we just use the `id`
property, as in `post.id`.

```php
BelongsTo::make('Post'),

DependencyContainer::make([
    Boolean::make('Visible')
])
->dependsOn('post.id', 2)
```

When the `Post` resource with `id` 2 is being selected, a `Boolean` field will appear.

The form and the validation compare the id the form submits for the relation, the detail page compares the `id` of
the related resource. Use `id` as the property: the form only knows the id of the selected resource.

## BelongsToMany dependency

A [BelongsToMany](https://nova.laravel.com/docs/v4/resources/relationships#belongstomany) setup is similar to that
of a [BelongsTo](https://nova.laravel.com/docs/v4/resources/relationships#belongsto).

The `dependsOn` method should be pointing to the name of the intermediate table. If it is called `role_user`, the setup
should be

```php
BelongsToMany::make('Roles')
	->fields(function() {
		return [
			DependencyContainer::make([
			    // pivot field rules_all
			    Boolean::make('Rules All', 'rules_all')
			])
			->dependsOn('role_user', 1)
		]
	}),
```

If the pivot field name occurs multiple times, consider
using [custom intermediate table models](https://laravel.com/docs/eloquent-relationships#defining-custom-intermediate-table-models)
and define it in the appropriate model relation methods. The only reliable solution I found was using mutators to get/set
a field which was being used multiple times. Although this may seem ugly, the events which should be fired on the
intermediate model instance, when using an Observer, would work unreliable with every new release of Nova.

> If Nova becomes reliable firing eloquent events on the intermediate table, I will update this examples with a more
> elegant approach using events instead.

Here is an (ugly) example of a get/set mutator setup for an intermediate table using a pivot field called `type`.

```php
// model User
class User ... { 
    public function roles() {
        return $this->belongsToMany->using(RoleUser::class)->withPivot('rules_all');
    }
}

// model Role
class Role ... { 
    public function users() {
        return $this->belongsToMany->using(RoleUser::class)->withPivot('rules_all');
    }
}

// intermediate table
use Illuminate\Database\Eloquent\Relations\Pivot;
class RoleUser extends Pivot {  

	protected $table 'role_user';

	public function getType1Attribute() {
	    return $this->type;
	}

	public function setType1Attribute($value) {
		$this->attributes['type'] = $value;
	}

	// ... repeat for as many types as needed
}
```

And now for the dependency container.

```php
->fields(function() {
	return [
		DependencyContainer::make([
		    // pivot field rules_all
		    Select::make('Type', 'type_1')
		    	->options([ 
		    		/* some options */ 
	    		])
		    	->displayUsingLabels()
		])
		->dependsOn('role_user', 1),
	
		DependencyContainer::make([
		    // pivot field rules_all
		    Select::make('Type', 'type_2')
		    	->options([ 
		    		/* different options */ 
	    		])
		    	->displayUsingLabels()
		])
		->dependsOn('role_user', 2),
		
		// .. and so on
	]
}),
```

## MorphTo dependency

A similar example taken from Novas documentation
for [MorphTo](https://nova.laravel.com/docs/v4/resources/relationships#morphto) is called commentable. It uses 3
Models; `Comment`, `Video` and `Post`. Here `Comment` has the morphable fields `commentable_id` and `commentable_type`

For a `MorphTo` dependency, the following construction is needed.

`Commentable` becomes lower case `commentable` and the value to depend on is the resource singular form. In this example
the dependency container will add two additional fields, `Additional Text` and `Visible`, only when the `Post` resource
is selected.

```php
MorphTo::make('Commentable')->types([
    Post::class,
    Video::class,
]),

DependencyContainer::make([
    Text::make('Additional Text', 'additional'),
    Boolean::make('Visible', 'visible')
])
->dependsOn('commentable', 'Post') 
```

## Workaround for index or details page

Use the field within resource methods `fieldsForCreate` or `fieldsForUpdate`:

```php
DependencyContainer::make([
    Select::make('Parent name', 'parent_id')
        ->options(...)
])->dependsOn('code', 'column'),
```

To display some values on index or details page,
use any field you like to display the value within resource methods `fieldsForIndex` or `fieldsForDetail`:

```php
Select::make('Parent name', 'parent_id')
        ->options(...),
        
// OR

Text::make('Parent name', 'parent_id'),
```

## Known limitations

- **Third-party containers:** there are open reports for [whitecube/nova-flexible-content](https://github.com/alexwenzel/nova-dependency-container/issues/36) ([#25](https://github.com/alexwenzel/nova-dependency-container/issues/25), [#37](https://github.com/alexwenzel/nova-dependency-container/issues/37)) and for Nova's repeater fields ([#50](https://github.com/alexwenzel/nova-dependency-container/issues/50)).

## Contributing

Pull requests are welcome and go against the `develop` branch; `master` holds the released code. Please add a test for every bug fix.

- JavaScript logic: `npm ci && npm test` (Vitest, needs no Nova).
- PHP tests: PHPUnit with Orchestra Testbench. They need Laravel Nova, which requires a license; see [AGENTS.md](https://github.com/alexwenzel/nova-dependency-container/blob/develop/AGENTS.md) for the exact commands.
- After changes below `resources/`, rebuild and commit `dist/` (see [AGENTS.md](https://github.com/alexwenzel/nova-dependency-container/blob/develop/AGENTS.md)).

Changes are listed in [CHANGELOG.md](CHANGELOG.md); release notes are published on the [releases page](https://github.com/alexwenzel/nova-dependency-container/releases).

## License

The MIT License (MIT). Please
see [License File](https://github.com/alexwenzel/nova-dependency-container/blob/master/LICENSE.md) for more information.
