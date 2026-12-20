import { describe, expect, it } from 'vitest'
import { printUrl } from '../pages/payslipPrint'
import { chipsOf, peopleFields } from './PeopleFilters'

const fields = peopleFields({ branches: [{ id: 'b1', label: 'HQ' }], departments: [{ id: 'd1', label: 'Sales' }, { id: 'none', label: 'No department' }], types: [] })

describe('the People filters', () => {
  it('names each filter in use, with several values in one chip', () => {
    expect(chipsOf(fields, { department: ['d1', 'none'], branch: 'b1', q: 'ama' }).map((c) => c.text)).toEqual(['Branch: HQ', 'Department: Sales, No department'])
    expect(chipsOf(fields, {})).toEqual([])
  })
})

describe('the payslip print page', () => {
  const r = '/print/payroll/x/payslips'
  it('keeps the filters and order of the list, and the paper chosen', () => {
    expect(printUrl(r, { department: ['Sales'], sort: 'net', dir: 'desc' }, [], { paper: 'a5', turn: 'auto' })).toBe(`${r}?department%5B%5D=Sales&sort=net&dir=desc&paper=a5&turn=auto`)
  })
  it('prints only the people ticked', () => {
    expect(printUrl(r, {}, ['1', '2'], { paper: 'two', turn: 'landscape' })).toBe(`${r}?ids%5B%5D=1&ids%5B%5D=2&paper=two&turn=landscape`)
  })
})
