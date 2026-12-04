import { describe, expect, it } from 'vitest'
import { chartOf, csvName, figure, tableCsv, tableText } from './askChart'

const tellers = {
  title: 'Sales 2026-11-01 to 2026-11-30 by teller',
  columns: ['Teller', 'Sales before tax', 'Receipts', 'Share'],
  rows: [['Felicia Obeng', 'GH₵ 68,433.84', '4195', '34.5 %'], ['Alberta Agyepong', 'GH₵ 45,188.02', '696', '22.8 %'], ['Prince Addrey', 'GH₵ 26,819.41', '1,675', '13.5 %']],
  note: 'Total GH₵ 198,468.97 (returns netted).',
}

describe('figure', () => {
  it('reads money, counts and percentages', () => {
    expect(figure('GH₵ 68,433.84')).toEqual({ prefix: 'GH₵ ', suffix: '', decimals: 2, value: 68433.84 })
    expect(figure('1,675')).toMatchObject({ value: 1675, decimals: 0 })
    expect(figure('34.5 %')).toMatchObject({ value: 34.5, suffix: ' %' })
    expect(figure('12 days')).toMatchObject({ value: 12, suffix: ' days' })
  })
  it('leaves dates and words alone', () => {
    expect(figure('2026-11-30')).toBeNull()
    expect(figure('Felicia Obeng')).toBeNull()
    expect(figure('')).toBeNull()
  })
})

describe('chartOf', () => {
  it('draws the money column as bars, by the first column', () => {
    const c = chartOf(tellers)!
    expect(c.kind).toBe('bars')
    if (c.kind !== 'bars') return
    expect(c.column).toBe('Sales before tax')
    expect(c.items.map((i) => i.name)).toEqual(['Felicia Obeng', 'Alberta Agyepong', 'Prince Addrey'])
    expect(c.format(68433.84)).toBe(`GH₵ ${(68433.84).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`)
  })
  it('draws days as a time chart', () => {
    const c = chartOf({ title: 'By day', columns: ['Day', 'Sales before tax'], rows: [['2026-11-01', 'GH₵ 10.00'], ['2026-11-02', 'GH₵ 12.50']] })!
    expect(c).toMatchObject({ kind: 'time', labels: ['1', '2'], values: [10, 12.5] })
  })
  it('keeps the largest when there are many rows', () => {
    const rows = Array.from({ length: 20 }, (_, i) => [`P${i}`, String(i + 1)])
    const c = chartOf({ title: 'T', columns: ['Product', 'Quantity'], rows })!
    expect(c.kind === 'bars' && c.items.length).toBe(12)
    expect(c.kind === 'bars' && c.items[0]).toEqual({ name: 'P19', value: 20 })
    expect(c.kind === 'bars' && c.of).toBe(20)
  })
  it('draws nothing for one row, codes or negative figures', () => {
    expect(chartOf({ ...tellers, rows: tellers.rows.slice(0, 1) })).toBeNull()
    expect(chartOf({ title: 'T', columns: ['Name', 'Code'], rows: [['a', '12'], ['b', '13']] })).toBeNull()
    expect(chartOf({ title: 'T', columns: ['Week', 'Net cash'], rows: [['a', '-12'], ['b', '13']] })).toBeNull()
  })
})

describe('copy and download', () => {
  it('copies as tab-separated text with the title and note', () => {
    expect(tableText(tellers).split('\n')).toEqual([tellers.title, 'Teller\tSales before tax\tReceipts\tShare',
      'Felicia Obeng\tGH₵ 68,433.84\t4195\t34.5 %', 'Alberta Agyepong\tGH₵ 45,188.02\t696\t22.8 %', 'Prince Addrey\tGH₵ 26,819.41\t1,675\t13.5 %', tellers.note])
  })
  it('writes a CSV Excel reads as UTF-8, quoting commas', () => {
    const csv = tableCsv(tellers)
    expect(csv.startsWith('﻿Teller,Sales before tax,Receipts,Share\r\n')).toBe(true)
    expect(csv).toContain('Felicia Obeng,"GH₵ 68,433.84",4195,34.5 %\r\n')
    expect(csvName(tellers.title)).toBe('sales-2026-11-01-to-2026-11-30-by-teller.csv')
  })
})
