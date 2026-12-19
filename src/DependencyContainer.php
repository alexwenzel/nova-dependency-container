<?php

namespace Alexwenzel\DependencyContainer;

use Aqjw\MedialibraryField\Fields\Medialibrary;
use Aqjw\MedialibraryField\Fields\Support\MediaCollectionRules;
use BackedEnum;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Arr;
use Laravel\Nova\Fields\Field;
use Laravel\Nova\Http\Requests\NovaRequest;
use Illuminate\Support\Str;

class DependencyContainer extends Field
{
    /**
     * The field's component.
     *
     * @var string
     */
    public $component = 'dependency-container';

    /**
     * @var bool
     */
    public $showOnIndex = false;

    /**
     * DependencyContainer constructor.
     *
     * @param      $fields
     * @param null $attribute
     * @param null $resolveCallback
     */
    public function __construct($fields, $attribute = null, $resolveCallback = null)
    {
        parent::__construct('', $attribute, $resolveCallback);

        $this->withMeta(['fields' => $fields]);
        $this->withMeta(['dependencies' => []]);
    }

    /**
     * Adds a dependency
     *
     * @param $field
     * @param $value
     * @return $this
     */
    public function dependsOn($field, $value)
    {
        return $this->withMeta([
            'dependencies' => array_merge($this->meta['dependencies'], [
                $this->getFieldLayout($field, $value),
            ]),
        ]);
    }

    /**
     * Adds a dependency for not
     *
     * @param $field
     * @return DependencyContainer
     */
    public function dependsOnNot($field, $value)
    {
        return $this->withMeta([
            'dependencies' => array_merge($this->meta['dependencies'], [
                array_merge($this->getFieldLayout($field), ['not' => $value]),
            ]),
        ]);
    }

    /**
     * Adds a dependency for not empty
     *
     * @param $field
     * @return DependencyContainer
     */
    public function dependsOnEmpty($field)
    {
        return $this->withMeta([
            'dependencies' => array_merge($this->meta['dependencies'], [
                array_merge($this->getFieldLayout($field), ['empty' => true]),
            ]),
        ]);
    }

    /**
     * Adds a dependency for not empty
     *
     * @param $field
     * @return DependencyContainer
     */
    public function dependsOnNotEmpty($field)
    {
        return $this->withMeta([
            'dependencies' => array_merge($this->meta['dependencies'], [
                array_merge($this->getFieldLayout($field), ['notEmpty' => true]),
            ]),
        ]);
    }

    /**
     * Adds a dependency for null or zero (0)
     *
     * @param $field
     * @param $value
     * @return $this
     */
    public function dependsOnNullOrZero($field)
    {
        return $this->withMeta([
            'dependencies' => array_merge($this->meta['dependencies'], [
                array_merge($this->getFieldLayout($field), ['nullOrZero' => true]),
            ]),
        ]);
    }

    /**
     * Adds a dependency for in
     *
     * @param $field
     * @param $array
     * @return $this
     */
    public function dependsOnIn($field, $array)
    {
        return $this->withMeta([
            'dependencies' => array_merge($this->meta['dependencies'], [
                array_merge($this->getFieldLayout($field), ['in' => $array]),
            ]),
        ]);
    }

    /**
     * Adds a dependency for not in
     *
     * @param $field
     * @param $array
     * @return $this
     */
    public function dependsOnNotIn($field, $array)
    {
        return $this->withMeta([
            'dependencies' => array_merge($this->meta['dependencies'], [
                array_merge($this->getFieldLayout($field), ['notin' => $array]),
            ]),
        ]);
    }

    /**
     * Get layout for a specified field. Dot notation will result in {field}.{property}. If no dot was found it will
     * result in {field}.{field}, as it was in previous versions by default.
     *
     * @param $field
     * @param $value
     * @return array
     */
    protected function getFieldLayout($field, $value = null)
    {
        if (count(($field = explode('.', $field))) === 1) {
            // backwards compatibility, property becomes field
            $field[1] = $field[0];
        }
        return [
            // literal form input name
            'field'    => $field[0],
            // property to compare
            'property' => $field[1],
            // value to compare
            'value'    => $value,
        ];
    }

    /**
     * Resolve dependency fields for display
     *
     * @param mixed $resource
     * @param null  $attribute
     */
    public function resolveForDisplay($resource, $attribute = null): void
    {
        foreach ($this->meta['fields'] as $field) {
            $field->resolveForDisplay($resource);
        }

        foreach ($this->meta['dependencies'] as $index => $dependency) {
            $satisfied = $this->dependencyMatches($dependency, $this->dependencyDisplayValueOf($resource, $dependency));

            // @todo: quickfix for MorphTo: dependsOn('commentable', 'Post') matches a *_type ending in \Post
            if (!$satisfied && $this->isValueDependency($dependency) && is_object($resource)
                && method_exists($resource, 'getAttribute')
                && !$this->isEmptyDependencyValue($dependency['value'] ?? null)) {
                $morphable_attribute = $resource->getAttribute($dependency['property'] . '_type');
                $satisfied = is_string($morphable_attribute)
                    && Str::endsWith($morphable_attribute, '\\' . $this->normalizeDependencyValue($dependency['value'] ?? null));
            }

            $this->meta['dependencies'][$index]['satisfied'] = $satisfied;
        }
    }

    /**
     * Value a dependency is compared with on the detail page. Without dot notation the property is an attribute of
     * the resource itself. With dot notation (`dependsOn('user.id', 2)`, a BelongsTo) it is the property of the
     * related resource, not of the shown one. A BelongsTo resolves `id` through its foreign key, so the detail page
     * neither queries the relation nor lazy loads it.
     *
     * @param mixed $resource
     * @param array $dependency
     * @return mixed
     */
    protected function dependencyDisplayValueOf($resource, array $dependency)
    {
        if (($dependency['field'] ?? $dependency['property']) === $dependency['property']) {
            return $this->dependencyValueOf($resource, $dependency['property']);
        }

        $field = $dependency['field'];
        $property = $dependency['property'];

        if ($resource instanceof Model) {
            if ($resource->relationLoaded($field)) {
                return data_get($resource->getRelation($field), $property);
            }

            if (method_exists($resource, $field) && ($relation = $resource->{$field}()) instanceof Relation) {
                // the foreign key is the owner's key: no query, and nothing a lazy loading guard could object to
                if ($relation instanceof BelongsTo && $relation->getOwnerKeyName() === $property) {
                    return $resource->getAttribute($relation->getForeignKeyName());
                }

                return data_get($relation->getResults(), $property);
            }
        }

        return data_get($resource, $field.'.'.$property);
    }

    /**
     * Value of a dependency's property on the resource shown on the detail page (model attribute or array key).
     *
     * @param mixed  $resource
     * @param string $property
     * @return mixed
     */
    protected function dependencyValueOf($resource, $property)
    {
        if (is_array($resource)) {
            return $resource[$property] ?? null;
        }

        return $resource->{$property};
    }

    /**
     * Resolve dependency fields
     *
     * @param mixed  $resource
     * @param string $attribute
     * @return array|mixed
     */
    public function resolve($resource, $attribute = null): void
    {
        foreach ($this->meta['fields'] as $field) {
            $field->resolve($resource, $attribute);
        }
    }

    /**
     * Forward fillInto request for each field in this container
     *
     * @trace fill/fillForAction -> fillInto -> *
     *
     * @param NovaRequest $request
     * @param             $model
     * @param             $attribute
     * @param null        $requestAttribute
     */
    public function fillInto(NovaRequest $request, $model, $attribute, $requestAttribute = null)
    {
        $callbacks = [];

        foreach ($this->meta['fields'] as $field) {
            /** @var Field $field */
            $callbacks[] = $field->fill($request, $model);
        }

        return function () use ($callbacks) {
            foreach ($callbacks as $callback) {
                if (is_callable($callback)) {
                    call_user_func($callback);
                }
            }
        };
    }

    /**
     * Checks whether to add validation rules
     *
     * @param NovaRequest $request
     * @return bool
     */
    public function areDependenciesSatisfied(NovaRequest $request)
    {
        if (!isset($this->meta['dependencies'])
            || !is_array($this->meta['dependencies'])) {
            return false;
        }

        foreach ($this->meta['dependencies'] as $dependency) {
            // the form submits the value under the field's attribute, not under the property (dot notation)
            if (!$this->dependencyMatches($dependency, $request->get($dependency['field'] ?? $dependency['property']))) {
                return false;
            }
        }

        return true;
    }

    /**
     * Whether a single dependency is met by the given value of its field. Every dependency has exactly one
     * operator (empty, notEmpty, nullOrZero, not, in, notin, otherwise value); the `value => null` that
     * getFieldLayout() adds to every dependency is only checked for dependsOn(). Same rules as
     * resources/js/dependencies.js.
     *
     * @param array $dependency
     * @param mixed $value
     * @return bool
     */
    protected function dependencyMatches(array $dependency, $value)
    {
        if (array_key_exists('empty', $dependency)) {
            return $this->isEmptyDependencyValue($value);
        }

        if (array_key_exists('notEmpty', $dependency)) {
            return !$this->isEmptyDependencyValue($value);
        }

        if (array_key_exists('nullOrZero', $dependency)) {
            $normalized = $this->normalizeDependencyValue($value);

            return $this->isEmptyDependencyValue($value)
                || ($this->isNumericDependencyValue($normalized) && (float) $normalized == 0);
        }

        if (array_key_exists('not', $dependency)) {
            return !$this->dependencyValuesEqual($value, $dependency['not']);
        }

        if (array_key_exists('in', $dependency)) {
            return $this->dependencyValueIn($value, $dependency['in']);
        }

        if (array_key_exists('notin', $dependency)) {
            return !$this->dependencyValueIn($value, $dependency['notin']);
        }

        return $this->dependencyValuesEqual($value, $dependency['value'] ?? null);
    }

    /**
     * Empty means null (also: missing), a string that is empty after trimming, an empty array, or the string
     * '[]' (Nova submits an empty multi-select as JSON). 0, '0' and false are values.
     *
     * @param mixed $value
     * @return bool
     */
    protected function isEmptyDependencyValue($value)
    {
        if ($value === null || $value === []) {
            return true;
        }

        return in_array($this->normalizeDependencyValue($value), ['', '[]'], true);
    }

    /**
     * Whether a normalized value is a number in decimal or exponent notation ('10', '10.00', '1e1').
     *
     * @param mixed $normalized a value returned by normalizeDependencyValue()
     * @return bool
     */
    protected function isNumericDependencyValue($normalized)
    {
        return is_string($normalized) && is_numeric($normalized);
    }

    /**
     * Normalizes a value for the comparison: BackedEnum -> its value, true/false -> '1'/'0',
     * numbers -> their string, strings (and objects with __toString) -> trimmed string.
     *
     * @param mixed $value
     * @return mixed
     */
    protected function normalizeDependencyValue($value)
    {
        if ($value instanceof BackedEnum) {
            $value = $value->value;
        }

        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }

        if (is_string($value) || (is_object($value) && method_exists($value, '__toString'))) {
            return trim((string) $value);
        }

        return $value;
    }

    /**
     * @param mixed $value
     * @param mixed $target
     * @return bool
     */
    protected function dependencyValuesEqual($value, $target)
    {
        if ($this->isEmptyDependencyValue($value) || $this->isEmptyDependencyValue($target)) {
            return $this->isEmptyDependencyValue($value) && $this->isEmptyDependencyValue($target);
        }

        $left = $this->normalizeDependencyValue($value);
        $right = $this->normalizeDependencyValue($target);

        if ($this->isNumericDependencyValue($left) && $this->isNumericDependencyValue($right)) {
            return (float) $left == (float) $right;
        }

        return $left === $right;
    }

    /**
     * @param mixed $value
     * @param array $list
     * @return bool
     */
    protected function dependencyValueIn($value, $list)
    {
        if ($this->isEmptyDependencyValue($value)) {
            return false;
        }

        foreach ((array) $list as $item) {
            if ($this->dependencyValuesEqual($value, $item)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether the dependency compares its `value` (dependsOn), i.e. has none of the other operators.
     *
     * @param array $dependency
     * @return bool
     */
    protected function isValueDependency(array $dependency)
    {
        foreach (['empty', 'notEmpty', 'nullOrZero', 'not', 'in', 'notin'] as $operator) {
            if (array_key_exists($operator, $dependency)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Get a rule set based on field property name
     *
     * @param NovaRequest $request
     * @param string      $methodName
     * @return array
     */
    protected function getSituationalRulesSet(NovaRequest $request, string $methodName = 'getRules')
    {
        $fieldsRules = [$this->attribute => []];

        // if dependencies are not satisfied
        // or no fields as dependency exist
        // return empty rules for dependency container
        if (!$this->areDependenciesSatisfied($request)
            || !isset($this->meta['fields'])
            || !is_array($this->meta['fields'])) {
            return $fieldsRules;
        }

        /** @var Field $field */
        foreach ($this->meta['fields'] as $field) {
            // if field is DependencyContainer, then add rules from dependant fields
            if ($field instanceof DependencyContainer && $methodName === "getRules") {
                $fieldsRules[Str::random()] = $field->getSituationalRulesSet($request, $methodName);
            } elseif ($field instanceof Medialibrary) {
                $rules = $field->{$methodName}($request);

                $fieldsRules[$field->attribute] = MediaCollectionRules::make(
                    $rules,
                    $request,
                    $field,
                );
            } else {
                $fieldsRules[$field->attribute] = $field->{$methodName}($request);
            }
        }

        // simplify nested rules to one level
        return $this->array_simplify($fieldsRules);
    }

    /**
     * @param $array
     * @return array
     */
    protected function array_simplify($array): array
    {
        $result = [];

        foreach ($array as $key => $value) {
            if (is_string($key) && is_array($value) && !empty($value)) {
                if (count(array_filter(array_keys($value), 'is_string')) > 0) {
                    $result = array_merge($result, $this->array_simplify($value));
                } else {
                    $result[$key] = $value;
                }
            }
        }

        return $result;
    }

    /**
     * Get the validation rules for this field.
     *
     * @param NovaRequest $request
     * @return array
     */
    public function getRules(NovaRequest $request): array
    {
        return $this->getSituationalRulesSet($request);
    }

    /**
     * Get the creation rules for this field.
     *
     * @param NovaRequest $request
     * @return array|string
     */
    public function getCreationRules(NovaRequest $request): array
    {
        $fieldsRules = $this->getSituationalRulesSet($request, 'getCreationRules');

        return array_merge_recursive(
            $this->getRules($request),
            $fieldsRules
        );
    }

    /**
     * Get the update rules for this field.
     *
     * @param NovaRequest $request
     * @return array
     */
    public function getUpdateRules(NovaRequest $request): array
    {
        $fieldsRules = $this->getSituationalRulesSet($request, 'getUpdateRules');

        return array_merge_recursive(
            $this->getRules($request),
            $fieldsRules
        );
    }
}
