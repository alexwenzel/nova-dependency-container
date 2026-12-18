/**
 * Decides whether a dependency container is shown in the form.
 *
 * Extracted 1:1 from FormField.vue (`updateDependencyStatus`) so it can be tested without Nova.
 * It keeps the current behaviour on purpose, including its quirks: the container is shown as soon as
 * ANY dependency is met (OR), values are compared loosely (`==`, while `in`/`notin` use the strict
 * `Array.includes`), and `nullOrZero` checks
 * `1 < indexOf(...)`. The server side (`DependencyContainer::areDependenciesSatisfied`) differs in
 * places; tests/fixtures/dependency-cases.json lists the differences. Do not change the behaviour here
 * without a test that documents the change.
 *
 * @param {Array<Object>} dependencies the container's `dependencies` meta (see DependencyContainer::getFieldLayout)
 * @param {Object} values current values of the watched fields, keyed by field attribute
 * @param {string} attributePrefix the container's own attribute, prepended to each dependency field
 * @returns {boolean}
 */
export function isSatisfied(dependencies, values, attributePrefix) {
    for (let dependency of dependencies) {

        // #93 compatability with flexible-content, which adds a generated attribute for each field
        let dependencyValue = values[(attributePrefix + dependency.field)];
        if (dependency.hasOwnProperty('empty') && !dependencyValue) {
            return true;
        }

        if (dependency.hasOwnProperty('notEmpty') && dependencyValue) {
            return true;
        }

        if (dependency.hasOwnProperty('nullOrZero') && 1 < [undefined, null, 0, '0', ''].indexOf(dependencyValue)) {
            return true;
        }

        if (dependency.hasOwnProperty('not') && dependencyValue != dependency.not) {
            return true;
        }

        if (dependency.hasOwnProperty('in') && dependency.in.includes(dependencyValue)) {
            return true;
        }

        if (dependency.hasOwnProperty('notin') && !dependency.notin.includes(dependencyValue)) {
            return true;
        }

        // perform this check only, if dependency has not other conditions applied
        // like: empty,notEmpty,nullOrZero,not,in,notin
        if (dependency.hasOwnProperty('value')
            && dependencyValue == dependency.value
            && !dependency.hasOwnProperty('in')
            && !dependency.hasOwnProperty('notin')
        ) {
            return true;
        }
    }

    return false;
}
