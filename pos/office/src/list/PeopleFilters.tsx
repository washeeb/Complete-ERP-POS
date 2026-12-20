import { Tag, TagGroup } from '@fluentui/react-components'
import { useState } from 'react'
import type { Option as Choice } from '../api'
import { Choose, ChooseMany, TextField } from '../form/Fields'
import { FilterPanel } from './FilterPanel'
import { list, type Params, str } from './query'

/** One filter: several values (many), one value, or a date. */
export type FilterField = { key: string; label: string; options?: Choice[]; many?: boolean; date?: boolean }

export type PeopleOptions = { branches: Choice[]; departments: Choice[]; types: Choice[] }

/** Branch, department and employment type: the same three on every People list (owner 2026-12-20). */
export const peopleFields = (o?: PeopleOptions): FilterField[] => [
  { key: 'branch', label: 'Branch', options: o?.branches ?? [], many: true },
  { key: 'department', label: 'Department', options: o?.departments ?? [], many: true },
  { key: 'type', label: 'Employment type', options: o?.types ?? [], many: true },
]

/** The filters in use, each as a short text and what clears it. */
export function chipsOf(fields: FilterField[], params: Params): { key: string; text: string; clear: Params }[] {
  const name = (f: FilterField, v: string) => (f.date ? new Date(`${v}T00:00:00`).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' }) : f.options?.find((o) => o.id === v)?.label ?? v)
  return fields.flatMap((f) => {
    const v = list(params, f.key).filter(Boolean)
    return v.length ? [{ key: f.key, text: `${f.label}: ${v.map((x) => name(f, x)).join(', ')}`, clear: { [f.key]: '' } }] : []
  })
}

/** The Filters button and panel for these fields. Nothing is applied until Apply. */
export function Filters({ fields, params, set }: { fields: FilterField[]; params: Params; set: (p: Params) => void }) {
  const now = () => Object.fromEntries(fields.map((f) => [f.key, f.many ? list(params, f.key) : str(params, f.key)])) as Params
  const [v, setV] = useState<Params>(now)
  return (
    <FilterPanel count={chipsOf(fields, params).length} onOpen={() => setV(now())} onClear={() => set(Object.fromEntries(fields.map((f) => [f.key, ''])))} onApply={() => set(v)}>
      {fields.map((f) => (f.many
        ? <ChooseMany key={f.key} label={f.label} options={f.options ?? []} value={list(v, f.key)} placeholder="Any" onChange={(x) => setV((o) => ({ ...o, [f.key]: x }))} />
        : f.date
          ? <TextField key={f.key} label={f.label} type="date" value={str(v, f.key)} onChange={(x) => setV((o) => ({ ...o, [f.key]: x }))} />
          : <Choose key={f.key} label={f.label} options={f.options ?? []} value={str(v, f.key)} placeholder="Any" clearable onChange={(x) => setV((o) => ({ ...o, [f.key]: x }))} />))}
    </FilterPanel>
  )
}

/** The filters in use above the list; each can be taken off. */
export function FilterChips({ fields, params, set }: { fields: FilterField[]; params: Params; set: (p: Params) => void }) {
  const chips = chipsOf(fields, params)
  if (!chips.length) return null
  return (
    <TagGroup style={{ marginBottom: 10, flexWrap: 'wrap', rowGap: 6 }} aria-label="Filters in use" onDismiss={(_, d) => { const c = chips.find((x) => x.key === d.value); if (c) set(c.clear) }}>
      {chips.map((c) => <Tag key={c.key} value={c.key} dismissible dismissIcon={{ 'aria-label': `Remove ${c.text}` }} size="small">{c.text}</Tag>)}
    </TagGroup>
  )
}
