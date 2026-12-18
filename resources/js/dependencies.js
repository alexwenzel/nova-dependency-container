/**
 * Decides whether a dependency container is shown in the form (FormField.vue).
 *
 * The same rules apply on the server (`DependencyContainer::areDependenciesSatisfied()` for validation,
 * `resolveForDisplay()` for the detail page) and are pinned for all layers by
 * tests/fixtures/dependency-cases.json (alexwenzel/nova-components#38):
 *
 * - Every dependency has exactly one operator (`empty`, `notEmpty`, `nullOrZero`, `not`, `in`, `notin`,
 *   otherwise `value`). The `value: null` every dependency carries is not checked for the others.
 * - Several dependencies are combined with AND; without dependencies the container stays hidden.
 * - Empty means `undefined`, `null`, a string that is empty after trimming, an empty array, or the
 *   string `'[]'` (Nova submits an empty multi-select as JSON). `0`, `'0'` and `false` are values.
 * - Values are normalized: `true` -> `'1'`, `false` -> `'0'`, number -> its string, string -> trimmed.
 *   If both normalized values are numeric (`'10.00'`, `'1e1'`), they are compared as numbers,
 *   otherwise strictly. An empty value only equals an empty target.
 *
 * @param {Array<Object>} dependencies the container's `dependencies` meta (see DependencyContainer::getFieldLayout)
 * @param {Object} values current values of the watched fields, keyed by field attribute
 * @param {string} attributePrefix the container's own attribute, prepended to each dependency field
 * @returns {boolean}
 */
export function isSatisfied(dependencies, values, attributePrefix) {
    return dependencies.length > 0 && dependencies.every(dependency =>
        // #93 compatability with flexible-content, which adds a generated attribute for each field
        matches(dependency, values[(attributePrefix + dependency.field)])
    );
}

/**
 * Decides whether a dependency container is shown on the detail page (DetailField.vue). The server has
 * already marked each dependency as `satisfied` (DependencyContainer::resolveForDisplay()); like the form,
 * the container is shown only when every dependency is satisfied.
 *
 * @param {Array<Object>} dependencies the container's `dependencies` meta, each with `satisfied`
 * @returns {boolean}
 */
export function isSatisfiedOnDetail(dependencies) {
    return dependencies.length > 0 && dependencies.every(dependency => dependency.satisfied === true);
}

/**
 * Whether a single dependency is met by the given value of its field.
 *
 * @param {Object} dependency one entry of the `dependencies` meta
 * @param {*} value the field's current value
 * @returns {boolean}
 */
export function matches(dependency, value) {
    const has = key => Object.prototype.hasOwnProperty.call(dependency, key);

    if (has('empty')) {
        return isEmpty(value);
    }

    if (has('notEmpty')) {
        return !isEmpty(value);
    }

    if (has('nullOrZero')) {
        return isEmpty(value) || (isNumeric(normalize(value)) && Number(normalize(value)) === 0);
    }

    if (has('not')) {
        return !equals(value, dependency.not);
    }

    if (has('in')) {
        return isIn(value, dependency.in);
    }

    if (has('notin')) {
        return !isIn(value, dependency.notin);
    }

    return equals(value, dependency.value);
}

/**
 * @param {*} value
 * @returns {boolean} true for undefined, null, strings that are empty after trimming, empty arrays and '[]'
 */
export function isEmpty(value) {
    if (value === undefined || value === null) {
        return true;
    }

    if (Array.isArray(value)) {
        return value.length === 0;
    }

    return typeof value === 'string' && ['', '[]'].includes(value.trim());
}

// decimal notation with optional exponent, like PHP's is_numeric() on a trimmed string (no hex, no Infinity)
const NUMERIC = /^[+-]?([0-9]+(\.[0-9]*)?|\.[0-9]+)([eE][+-]?[0-9]+)?$/;

/**
 * @param {*} normalized a value returned by normalize()
 * @returns {boolean}
 */
export function isNumeric(normalized) {
    return typeof normalized === 'string' && NUMERIC.test(normalized);
}

/**
 * @param {*} value
 * @returns {*} booleans as '1'/'0', numbers as string, strings trimmed, anything else unchanged
 */
export function normalize(value) {
    if (typeof value === 'boolean') {
        return value ? '1' : '0';
    }

    if (typeof value === 'number') {
        return String(value);
    }

    if (typeof value === 'string') {
        return value.trim();
    }

    return value;
}

function equals(value, target) {
    if (isEmpty(value) || isEmpty(target)) {
        return isEmpty(value) && isEmpty(target);
    }

    const left = normalize(value);
    const right = normalize(target);

    if (isNumeric(left) && isNumeric(right)) {
        return Number(left) === Number(right);
    }

    return left === right;
}

function isIn(value, list) {
    // a PHP array with non-sequential keys arrives as an object
    return !isEmpty(value) && Object.values(list || []).some(item => equals(value, item));
}
