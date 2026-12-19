<?php

namespace Alexwenzel\DependencyContainer;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Laravel\Nova\Fields\FieldCollection;
use Laravel\Nova\Http\Requests\NovaRequest;

trait HasDependencies
{
    use HasChildFields;

    /**
     * @param  NovaRequest  $request
     * @return FieldCollection
     */
    public function availableFields(NovaRequest $request): FieldCollection
    {
        $method = $this->fieldsMethod($request);

        // needs to be filtered once to resolve Panels
        $fields = $this->filter($this->{$method}($request));
        $availableFields = [];

        foreach ($fields as $field) {
            if ($field instanceof DependencyContainer) {
                $availableFields[] = $this->filterFieldForRequest($field, $request);
                // Lookup routes need the children whether the container is shown or not: the create form has no
                // model and the request carries no dependency values.
                if ($this->isDependencyLookupRoute()
                    || $field->areDependenciesSatisfied($request)
                    || $this->extractableRequest($request, $this->model())) {
                    if ($this->doesRouteRequireChildFields()) {
                        $this->extractChildFields($field->meta['fields']);
                    }
                }
            } else {
                $availableFields[] = $this->filterFieldForRequest($field, $request);
            }
        }

        if ($this->childFieldsArr) {
            $availableFields = array_merge($availableFields, $this->childFieldsArr);
        }

        $availableFields = new FieldCollection(array_values($this->filter($availableFields)));

        return $availableFields;
    }

    /**
     * Check if request needs to extract child fields
     *
     * @param  NovaRequest  $request
     * @param  mixed  $model
     * @return bool
     */
    protected function extractableRequest(NovaRequest $request, $model)
    {
        // if form was submitted to update (method === 'PUT')
        if ($request->isUpdateOrUpdateAttachedRequest() && $request->method() == 'PUT') {
            return false;
        }

        // if form was submitted to create and new resource
        if ($request->isCreateOrAttachRequest() && $model->id === null) {
            return false;
        }

        return true;
    }

    /**
     * @param  mixed  $field
     * @param  NovaRequest  $request
     * @return mixed
     *
     * @todo: implement
     */
    public function filterFieldForRequest($field, NovaRequest $request)
    {
        // @todo: filter fields for request, e.g. show/hideOnIndex, create, update or whatever
        return $field;
    }

    /**
     * @return bool
     */
    protected function doesRouteRequireChildFields(): bool
    {
        return $this->isDependencyLookupRoute() || Str::endsWith((string) Route::currentRouteAction(), [
            'FieldDestroyController@handle',
            'ResourceUpdateController@handle',
            'ResourceStoreController@handle',
            'AssociatableController@index',
            'MorphableController@index',
        ]);
    }

    /**
     * Whether the current route looks a field up by its attribute (options of a BelongsTo, deleting a file,
     * Trix attachments). Nova 4 registers these controllers as invokable, and the route's action name is then
     * the bare class name (`Controller`, in some Laravel versions `Controller@__invoke`), which
     * doesRouteRequireChildFields() never matched, so these routes could not find a field inside a
     * container. The routes that save the resource or send the form's fields to the browser stay out: the
     * container fills and validates its children itself, and the form would show every child twice.
     *
     * @return bool
     */
    protected function isDependencyLookupRoute(): bool
    {
        $action = (string) Route::currentRouteAction();

        if (Str::startsWith($action, 'Laravel\\Nova\\Http\\Controllers\\FieldAttachmentController@')) {
            return true;
        }

        return in_array(Str::before($action, '@__invoke'), [
            'Laravel\\Nova\\Http\\Controllers\\AssociatableController',
            'Laravel\\Nova\\Http\\Controllers\\FieldDestroyController',
        ], true);
    }
}
