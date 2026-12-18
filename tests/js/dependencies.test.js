import {describe, expect, it} from 'vitest'
import {isSatisfied, isSatisfiedOnDetail} from '../../resources/js/dependencies'
import table from '../fixtures/dependency-cases.json'

// The form layer of the shared operator table. The table describes the target behaviour, the same
// for form, validation and detail (see the fixture's description).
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

    it('shows the container only when every dependency is met (AND, #36)', () => {
        const two = [
            {field: 'x', property: 'x', value: 'a'},
            {field: 'y', property: 'y', value: 'b'},
        ]
        expect(isSatisfied(two, {x: 'a', y: 'b'}, '')).toBe(true)
        expect(isSatisfied(two, {x: 'a', y: 'other'}, '')).toBe(false)
        expect(isSatisfied(two, {x: 'other', y: 'b'}, '')).toBe(false)
    })

    it('checks exactly one operator per dependency and ignores the value: null fallback (#37)', () => {
        const notEmpty = [{field: 'x', property: 'x', value: null, notEmpty: true}]
        expect(isSatisfied(notEmpty, {}, '')).toBe(false)
        expect(isSatisfied(notEmpty, {x: null}, '')).toBe(false)

        const nullOrZero = [{field: 'x', property: 'x', value: null, nullOrZero: true}]
        expect(isSatisfied(nullOrZero, {x: 1}, '')).toBe(false)
        expect(isSatisfied(nullOrZero, {}, '')).toBe(true)
    })

    it('treats undefined, null and blank strings as empty, but not 0, "0" or false (#46)', () => {
        const empty = [{field: 'x', property: 'x', value: null, empty: true}]
        for (const value of [undefined, null, '', '   ']) {
            expect(isSatisfied(empty, {x: value}, '')).toBe(true)
        }
        for (const value of [0, '0', false, 'a']) {
            expect(isSatisfied(empty, {x: value}, '')).toBe(false)
        }
    })

    it('normalizes values before a strict comparison (#38, #46)', () => {
        const isTrue = [{field: 'x', property: 'x', value: true}]
        expect(isSatisfied(isTrue, {x: '1'}, '')).toBe(true)
        expect(isSatisfied(isTrue, {x: 1}, '')).toBe(true)
        expect(isSatisfied(isTrue, {x: '0'}, '')).toBe(false)

        const isZero = [{field: 'x', property: 'x', value: 0}]
        expect(isSatisfied(isZero, {x: ''}, '')).toBe(false)
        expect(isSatisfied(isZero, {x: false}, '')).toBe(true)

        const padded = [{field: 'x', property: 'x', value: 'a'}]
        expect(isSatisfied(padded, {x: ' a '}, '')).toBe(true)

        const inList = [{field: 'x', property: 'x', value: null, in: [1, ' b ']}]
        expect(isSatisfied(inList, {x: '1'}, '')).toBe(true)
        expect(isSatisfied(inList, {x: 'b'}, '')).toBe(true)
        expect(isSatisfied(inList, {x: null}, '')).toBe(false)
    })

    it('lets an empty value satisfy dependsOnNot and dependsOnNotIn, and an empty target match only empty values', () => {
        expect(isSatisfied([{field: 'x', property: 'x', value: null, not: 'a'}], {}, '')).toBe(true)
        expect(isSatisfied([{field: 'x', property: 'x', value: null, notin: ['a']}], {x: ''}, '')).toBe(true)
        expect(isSatisfied([{field: 'x', property: 'x', value: null}], {x: ''}, '')).toBe(true)
        expect(isSatisfied([{field: 'x', property: 'x', value: null}], {x: 0}, '')).toBe(false)
        expect(isSatisfied([{field: 'x', property: 'x', value: null, not: null}], {x: null}, '')).toBe(false)
    })
})

describe('numbers and arrays', () => {
    it('compares numeric strings as numbers, everything else strictly', () => {
        const ten = [{field: 'x', property: 'x', value: 10}]
        for (const value of ['10.00', '1e1', '+10', '10.', ' 10 ', 10]) {
            expect(isSatisfied(ten, {x: value}, '')).toBe(true)
        }
        for (const value of ['0x0A', '10a', '1 0', '', 'Infinity']) {
            expect(isSatisfied(ten, {x: value}, '')).toBe(false)
        }
        expect(isSatisfied([{field: 'x', property: 'x', value: '.5'}], {x: '0.50'}, '')).toBe(true)
    })

    it('treats "0.0" and "-0" as zero, but not "0x0"', () => {
        const nullOrZero = [{field: 'x', property: 'x', value: null, nullOrZero: true}]
        expect(isSatisfied(nullOrZero, {x: '0.0'}, '')).toBe(true)
        expect(isSatisfied(nullOrZero, {x: '-0'}, '')).toBe(true)
        expect(isSatisfied(nullOrZero, {x: '0x0'}, '')).toBe(false)
    })

    it('treats an empty array and the JSON "[]" as empty', () => {
        const empty = [{field: 'x', property: 'x', value: null, empty: true}]
        expect(isSatisfied(empty, {x: []}, '')).toBe(true)
        expect(isSatisfied(empty, {x: ' [] '}, '')).toBe(true)
        expect(isSatisfied(empty, {x: ['a']}, '')).toBe(false)
    })
})

describe('isSatisfiedOnDetail()', () => {
    it('shows the container only when every dependency is satisfied (AND, #36)', () => {
        expect(isSatisfiedOnDetail([{satisfied: true}, {satisfied: true}])).toBe(true)
        expect(isSatisfiedOnDetail([{satisfied: true}, {satisfied: false}])).toBe(false)
        expect(isSatisfiedOnDetail([{satisfied: false}, {satisfied: true}])).toBe(false)
    })

    it('is false without dependencies, as in the form', () => {
        expect(isSatisfiedOnDetail([])).toBe(false)
    })
})
