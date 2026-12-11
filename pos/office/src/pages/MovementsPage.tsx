import {
  Button, Dropdown, Field, Input, makeStyles, MessageBar, MessageBarBody, MessageBarTitle, Option, SearchBox, Tag, TagGroup, Text, tokens,
} from '@fluentui/react-components'
import { useEffect, useState } from 'react'
import { api, type FoundProduct, type MovementRow, type MovementsOptions, type Option as Choice } from '../api'
import { DataTable, Pager, type Column } from '../list/DataTable'
import { ExportMenu } from '../list/ExportMenu'
import { Cards, PageHead, PeriodButtons, usePageStyles, when } from '../list/ListParts'
import { list, serialize, str, useQueryParams, type Params } from '../list/query'
import { useList } from '../list/useList'
import { FilterPanel, ItemFilter } from '../list/FilterPanel'
import { navigate } from '../nav'

const useStyles = makeStyles({
  bar: { display: 'flex', alignItems: 'center', gap: '8px', flexWrap: 'wrap', marginBottom: '10px' },
  search: { flex: '1 1 260px', maxWidth: '420px' },
  filters: { display: 'grid', gap: '12px' },
  pair: { display: 'grid', gridTemplateColumns: '1fr 1fr', gap: '8px', '& > *': { minWidth: 0 } },
  muted: { color: tokens.colorNeutralForeground3 },
})

/**
 * The stock ledger (release 3): every movement of stock, newest first — sales, returns, deliveries, transfers, counts,
 * adjustments — with who and why. Nothing here is ever changed; a mistake is put right by a new movement. Search a
 * product, choose the period, filter by kind, warehouse, category, brand or person. A row opens its product.
 */
export function MovementsPage() {
  const page = usePageStyles()
  const s = useStyles()
  const [params, set] = useQueryParams()
  const [options, setOptions] = useState<MovementsOptions | null>(null)
  const { data, loading, error } = useList(api.movements, serialize(params))
  const [q, setQ] = useState(str(params, 'q'))
  useEffect(() => { api.movementsOptions().then(setOptions).catch(() => undefined) }, [])
  useEffect(() => {
    const t = setTimeout(() => { if (q !== str(params, 'q')) set({ q }) }, 300)
    return () => clearTimeout(t)
  }, [q]) // eslint-disable-line react-hooks/exhaustive-deps

  const names = (opts: Choice[] | undefined, ids: string[]) => ids.map((id) => opts?.find((o) => o.id === id)?.label ?? id).join(', ')
  const columns: Column<MovementRow>[] = [
    { key: 'at', label: 'When', sort: 'occurred_at', render: (r) => when(r.at) },
    { key: 'product', label: 'Product', render: (r) => <><Text weight="semibold">{r.product}</Text><Text block size={200} font="monospace" className={s.muted}>{r.sku}</Text></> },
    { key: 'type', label: 'What', render: (r) => <>{r.type}{r.reason && <Text block size={200} className={s.muted}>{r.reason}</Text>}</> },
    { key: 'warehouse', label: 'Warehouse', render: (r) => r.warehouse ?? '—' },
    { key: 'entered', label: 'Entered', end: true, render: (r) => r.entered },
    { key: 'qty', label: 'Base qty', end: true, render: (r) => (
      <Text weight="semibold" style={{ color: r.in ? 'var(--zx-good)' : 'var(--zx-bad)' }}>{r.in && !r.qty.startsWith('-') ? '+' : ''}{r.qty} <Text size={200} className={s.muted}>{r.unit}</Text></Text>) },
    ...(data?.card ? [{ key: 'balance', label: 'Balance after', end: true, render: (r: MovementRow) => (
      <Text weight="semibold">{r.balance ?? '—'} <Text size={200} className={s.muted}>{r.unit}</Text></Text>) }] : []),
    { key: 'prepared_by', label: 'Prepared by', render: (r) => r.prepared_by ?? r.by ?? '—' },
    { key: 'by', label: 'Posted by', render: (r) => r.by ?? '—' },
  ]
  const chips: { key: string; text: string; clear: Params }[] = [
    ...(str(params, 'product') ? [{ key: 'product', text: `Product: ${data?.product ?? '…'}`, clear: { product: '', product_name: '' } }] : []),
    ...(list(params, 'types').length ? [{ key: 'types', text: `What: ${names(options?.types, list(params, 'types'))}`, clear: { types: [] } }] : []),
    ...(list(params, 'warehouses').length ? [{ key: 'warehouses', text: `Warehouse: ${names(options?.warehouses, list(params, 'warehouses'))}`, clear: { warehouses: [] } }] : []),
    ...(list(params, 'categories').length ? [{ key: 'categories', text: `Category: ${names(options?.categories, list(params, 'categories'))}`, clear: { categories: [] } }] : []),
    ...(list(params, 'brands').length ? [{ key: 'brands', text: `Brand: ${names(options?.brands, list(params, 'brands'))}`, clear: { brands: [] } }] : []),
    ...(str(params, 'by') ? [{ key: 'by', text: `Posted by: ${names(options?.people, [str(params, 'by')])}`, clear: { by: '' } }] : []),
    ...(str(params, 'from') || str(params, 'to') ? [{ key: 'dates', text: `${str(params, 'from') || '…'} to ${str(params, 'to') || 'today'}`, clear: { from: '', to: '' } }] : []),
  ]

  return (
    <div className={page.page}>
      <PageHead title="Stock ledger" hint="Every movement of stock, newest first, with who and why. Nothing here changes: a mistake is put right by a new movement." />
      <div className={s.bar}>
        <SearchBox className={s.search} placeholder="Product: SKU, name or barcode" value={q} onChange={(_, d) => setQ(d.value)} aria-label="Search the stock ledger" />
        <PeriodButtons value={str(params, 'period')} onChange={(v) => set({ period: v, from: '', to: '' })} />
        <Filters options={options} params={params} productName={data?.product ?? null} onApply={set} />
        <ExportMenu list="movements" query={serialize(params)} total={data?.total ?? null} />
      </div>
      {chips.length > 0 && (
        <TagGroup style={{ marginBottom: 10 }} aria-label="Filters in use" onDismiss={(_, d) => { const c = chips.find((x) => x.key === d.value); if (c) set(c.clear) }}>
          {chips.map((c) => <Tag key={c.key} value={c.key} dismissible dismissIcon={{ 'aria-label': `Remove ${c.text}` }} size="small">{c.text}</Tag>)}
        </TagGroup>
      )}
      {error && <Text style={{ color: tokens.colorPaletteRedForeground1 }}>{error}</Text>}
      {data?.card && <Cards items={[
        { label: data.card.dated ? 'On hand at the start' : 'Opening', value: `${data.card.opening} ${data.card.unit ?? ''}` },
        { label: 'Came in', value: `${data.card.in} ${data.card.unit ?? ''}`, tone: 'var(--zx-good)' },
        { label: 'Went out', value: `${data.card.out} ${data.card.unit ?? ''}` },
        { label: data.card.dated ? 'On hand at the end' : 'On hand now', value: `${data.card.closing} ${data.card.unit ?? ''}`,
          tone: Number(data.card.closing.replace(/,/g, '')) < 0 ? 'var(--zx-bad)' : undefined },
      ]} />}
      {data?.card && <Text block size={200} className={s.muted} style={{ marginBottom: 8 }}>Balances cover {data.card.scope}. Choose one warehouse in the filters for its own balance.</Text>}
      {data && data.total === 0 && data.found.length > 0 && <NoMovements found={data.found} filtered={chips.some((c) => c.key !== 'product') || !!str(params, 'period')}
        onAll={() => set({ period: '', from: '', to: '', types: [], warehouses: [], categories: [], brands: [], by: '' })} />}
      <DataTable label="Stock ledger" columns={columns} rows={data?.rows ?? []} sort="occurred_at" dir={data?.dir ?? 'desc'} loading={loading}
        empty={data?.found.length ? 'Nothing to list.' : 'No movements match. Choose All, or clear a filter.'} onSort={(_, dir) => set({ dir })} onOpen={(r) => navigate(`/office/products/${r.product_id}`)} />
      {data && <Pager page={data.page} per={data.per} total={data.total} options={options?.per ?? [10, 25, 50, 100]}
        onPage={(p) => set({ page: String(p) })} onPer={(n) => set({ per: String(n) })} />}
    </div>
  )
}

/**
 * The search found the product but nothing to list: say so, with what it has on hand and when it last moved, so it
 * never looks as if the product is missing. "Never moved": set up, but never received, counted or sold.
 */
function NoMovements({ found, filtered, onAll }: { found: FoundProduct[]; filtered: boolean; onAll: () => void }) {
  return (
    <MessageBar intent="info" layout="multiline" style={{ marginBottom: 10 }}>
      <MessageBarBody>
        <MessageBarTitle>{found.length === 1 ? `${found[0].name}: no movements to show` : 'These products have no movements to show'}</MessageBarTitle>
        {found.map((f) => (
          <Text block key={f.id}>
            {found.length > 1 && <Text weight="semibold">{f.name}: </Text>}
            On hand {f.on_hand} {f.unit ?? ''}. {f.last_moved ? `Last moved ${when(f.last_moved)}${filtered ? ', outside the dates or filters chosen' : ''}.`
              : 'It has never moved: it was set up but never received, counted or sold.'}
            {' '}<Button size="small" appearance="transparent" onClick={() => navigate(`/office/products/${f.id}`)}>Open the product</Button>
          </Text>
        ))}
        {filtered && found.some((f) => f.last_moved) && <Button size="small" onClick={onAll}>Show all dates and kinds</Button>}
      </MessageBarBody>
    </MessageBar>
  )
}

/** Several of a kind (what, warehouse, category, brand), one person, dates. */
function Filters({ options, params, productName, onApply }: { options: MovementsOptions | null; params: Params; productName: string | null; onApply: (p: Params) => void }) {
  const s = useStyles()
  const read = () => ({ types: list(params, 'types'), warehouses: list(params, 'warehouses'), categories: list(params, 'categories'), brands: list(params, 'brands'),
    by: str(params, 'by'), from: str(params, 'from'), to: str(params, 'to'), product: str(params, 'product'), product_name: str(params, 'product_name') || productName || '' })
  const [f, setF] = useState(read)
  const count = ['types', 'warehouses', 'categories', 'brands'].filter((k) => list(params, k).length).length + ['by', 'from', 'to', 'product'].filter((k) => str(params, k)).length
  const many = (key: 'types' | 'warehouses' | 'categories' | 'brands', lbl: string, opts: Choice[]) => (
    <Field label={lbl}>
      <Dropdown multiselect placeholder="Any" value={f[key].map((id) => opts.find((o) => o.id === id)?.label ?? id).join(', ')} selectedOptions={f[key]}
        onOptionSelect={(_, d) => setF({ ...f, [key]: d.selectedOptions })}>
        {opts.map((o) => <Option key={o.id} value={o.id}>{o.label}</Option>)}
      </Dropdown>
    </Field>
  )
  return (
    <FilterPanel count={count} onOpen={() => setF(read())} onClear={() => onApply({ types: [], warehouses: [], categories: [], brands: [], by: '', from: '', to: '', product: '', product_name: '' })} onApply={() => onApply({ ...f, period: f.from || f.to ? '' : str(params, 'period') })}>
      <ItemFilter label="Product" id={f.product} name={f.product_name} onChange={(product, name) => setF({ ...f, product, product_name: name })} />
      <div className={s.filters}>
        {many('types', 'What', options?.types ?? [])}
        {many('warehouses', 'Warehouse', options?.warehouses ?? [])}
        {many('categories', 'Category', options?.categories ?? [])}
        {many('brands', 'Brand', options?.brands ?? [])}
        <Field label="Posted by">
          <Dropdown placeholder="Anyone" value={options?.people.find((p) => p.id === f.by)?.label ?? ''} selectedOptions={f.by ? [f.by] : []} onOptionSelect={(_, d) => setF({ ...f, by: d.optionValue ?? '' })}>
            <Option value="">Anyone</Option>
            {(options?.people ?? []).map((p) => <Option key={p.id} value={p.id}>{p.label}</Option>)}
          </Dropdown>
        </Field>
        <div className={s.pair}>
          <Field label="From"><Input type="date" value={f.from} onChange={(_, d) => setF({ ...f, from: d.value })} /></Field>
          <Field label="until"><Input type="date" value={f.to} onChange={(_, d) => setF({ ...f, to: d.value })} /></Field>
        </div>
      </div>
    </FilterPanel>
  )
}
