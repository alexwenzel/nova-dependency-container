import {describe, expect, it} from 'vitest'
import {isSatisfied} from '../../resources/js/dependencies'
import table from '../fixtures/dependency-cases.json'

// The form layer of the shared operator table. A case with a "deviation" pins the CURRENT
// behaviour of the form, which differs from validation and/or detail (see the fixture's description).
describe('isSatisfied() against tests/fixtures/dependency-cases.json', () => {
    it.each(table.cases.map(c => [c.id, c]))('%s', (id, c) => {
        expect(isSatisfied(c.serialized, c.values, '')).toBe(c.expected.form)
    })
})

describe('isSatisfied()', () => {
    const dependsOnA = [{field: 'x', property: 'x', value: 'a'}]

    it('is false without dependencies', () => {
        expect(isSatisfied([], {x: 'a'}, '')).toBe(false)
    })

    it('prefixes the field with the container attribute (flexible-content, #93)', () => {
        expect(isSatisfied(dependsOnA, {'block1__x': 'a'}, 'block1__')).toBe(true)
        expect(isSatisfied(dependsOnA, {x: 'a'}, 'block1__')).toBe(false)
    })

    it('reads the value by "field", not by "property" (dot notation)', () => {
        const dotNotation = [{field: 'user', property: 'id', value: 1}]
        expect(isSatisfied(dotNotation, {user: 1}, '')).toBe(true)
        expect(isSatisfied(dotNotation, {id: 1}, '')).toBe(false)
    })

    it('shows the container when any dependency is met (current behaviour: OR)', () => {
        const two = [
            {field: 'x', property: 'x', value: 'a'},
            {field: 'y', property: 'y', value: 'b'},
        ]
        expect(isSatisfied(two, {x: 'a', y: 'other'}, '')).toBe(true)
        expect(isSatisfied(two, {x: 'other', y: 'b'}, '')).toBe(true)
        expect(isSatisfied(two, {x: 'other', y: 'other'}, '')).toBe(false)
    })

    it('keeps the "1 < indexOf" check of nullOrZero (undefined and null only match via value: null)', () => {
        const withoutValue = [{field: 'x', property: 'x', nullOrZero: true}]
        expect(isSatisfied(withoutValue, {}, '')).toBe(false)
        expect(isSatisfied(withoutValue, {x: null}, '')).toBe(false)
        expect(isSatisfied(withoutValue, {x: 0}, '')).toBe(true)

        const asSerialized = [{field: 'x', property: 'x', value: null, nullOrZero: true}]
        expect(isSatisfied(asSerialized, {}, '')).toBe(true)
        expect(isSatisfied(asSerialized, {x: null}, '')).toBe(true)
    })

    it('does not use the value fallback for in/notin', () => {
        expect(isSatisfied([{field: 'x', property: 'x', value: null, in: ['a']}], {x: null}, '')).toBe(false)
        expect(isSatisfied([{field: 'x', property: 'x', value: null, notin: [null]}], {x: null}, '')).toBe(false)
    })
})
