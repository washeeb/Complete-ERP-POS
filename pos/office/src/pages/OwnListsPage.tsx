import { Badge, Button, MessageBar, MessageBarBody, Spinner, Tab, TabList, Text } from '@fluentui/react-components'
import { AddRegular } from '@fluentui/react-icons'
import { useState } from 'react'
import { api, type OwnList, type OwnListRow, type OwnListSave } from '../api'
import { Ask } from '../form/Ask'
import { TextField, Toggle } from '../form/Fields'
import { DataTable } from '../list/DataTable'
import { PageHead, usePageStyles } from '../list/ListParts'
import { str, useQueryParams } from '../list/query'
import { useList } from '../list/useList'
import { useProcStyles } from './ProcurementParts'

const LEAVE = 'leave_types'
const valuesOf = (r: OwnListRow | null): OwnListSave => ({
  code: r?.code ?? '', name: r?.name ?? '', flags: r?.flags ?? [], days: r?.days ?? '', paid: r?.paid ?? true, needs_document: r?.needs_document ?? false,
})

/** How an entry behaves, in the words of its list. */
const about = (list: OwnList, r: OwnListRow) => (list.key === LEAVE
  ? [r.days ? `${r.days} working days a year` : 'No yearly limit', r.paid ? 'paid' : 'unpaid', r.needs_document ? 'needs a document' : '']
  : list.flags.filter((f) => r.flags.includes(f.id)).map((f) => f.label)).filter(Boolean).join(' · ')

/**
 * Setup → Your own lists (owner 2026-12-24): what the company adds to the lists people choose from — reasons, sources,
 * categories, types of leave — and which of the system's own entries it hides. Each person sees the lists they may change.
 */
export function OwnListsPage() {
  const page = usePageStyles()
  const s = useProcStyles()
  const [params, set] = useQueryParams()
  const [refresh, setRefresh] = useState(0)
  const { data, loading, error } = useList(api.ownLists, '', refresh)
  const [edit, setEdit] = useState<{ row: OwnListRow | null; v: OwnListSave } | null>(null)
  const [note, setNote] = useState<{ ok: boolean; text: string } | null>(null)
  const [busy, setBusy] = useState(false)
  const list = data?.lists.find((l) => l.key === str(params, 'list')) ?? data?.lists[0]
  const finish = (x: { message: string }) => { setEdit(null); setNote({ ok: true, text: x.message }); setRefresh((n) => n + 1) }
  const put = (d: Partial<OwnListSave>) => setEdit((e) => (e ? { ...e, v: { ...e.v, ...d } } : e))
  const show = (r: OwnListRow) => {
    setBusy(true)
    api.showOwnList(list!.key, r.code, !r.shown).then(finish)
      .catch((e: unknown) => setNote({ ok: false, text: e instanceof Error ? e.message : String(e) })).finally(() => setBusy(false))
  }
  const v = edit?.v
  return (
    <div className={page.page}>
      <PageHead title="Your own lists" hint="Add your own entries to the lists people choose from, and hide the ones you never use. Nothing is deleted: old records keep what was chosen." />
      {error && <MessageBar intent="error" style={{ marginBottom: 12 }}><MessageBarBody>{error}</MessageBarBody></MessageBar>}
      {note && <MessageBar intent={note.ok ? 'success' : 'error'} style={{ marginBottom: 12 }}><MessageBarBody>{note.text}</MessageBarBody></MessageBar>}
      {!data && !error && <Spinner label="Reading your lists…" />}
      {data && list && <>
        <TabList selectedValue={list.key} onTabSelect={(_, d) => { setNote(null); set({ list: String(d.value) }) }} style={{ flexWrap: 'wrap', marginBottom: 8 }} aria-label="Which list">
          {data.lists.map((l) => <Tab key={l.key} value={l.key}>{l.label}</Tab>)}
        </TabList>
        <div className={s.bar}>
          <Text>{list.for}</Text>
          <span className={s.grow} />
          <Button appearance="primary" icon={<AddRegular />} onClick={() => { setNote(null); setEdit({ row: null, v: valuesOf(null) }) }}>Add your own</Button>
        </div>
        <DataTable<OwnListRow & { id: string }> label={list.label} rows={list.rows.map((r) => ({ ...r, id: r.code }))} sort="name" dir="asc" loading={loading} empty="Nothing in this list yet." onSort={() => undefined}
          onOpen={(r) => { if (r.own) { setNote(null); setEdit({ row: r, v: valuesOf(r) }) } }}
          columns={[
            { key: 'name', label: 'Name', render: (r) => <Text weight={r.own ? 'semibold' : 'regular'}>{r.name}</Text> },
            ...(list.key === LEAVE ? [] : [{ key: 'own', label: 'From', render: (r: OwnListRow) => (r.own ? 'You' : 'The system') }]),
            ...(list.key === LEAVE || list.flags.length > 0 ? [{ key: 'about', label: 'How it works', render: (r: OwnListRow) => about(list, r) }] : []),
            { key: 'shown', label: 'Status', render: (r) => <Badge appearance="tint" color={r.shown ? 'success' : 'subtle'}>{r.shown ? 'In use' : 'Hidden'}</Badge> },
            { key: 'act', label: '', render: (r) => (r.can_hide || !r.shown) && (
              <Button size="small" appearance="subtle" disabled={busy} aria-label={`${r.shown ? 'Hide' : 'Show'} ${r.name}`} onClick={(e) => { e.stopPropagation(); show(r) }}>{r.shown ? 'Hide' : 'Show again'}</Button>
            ) },
          ]} />
      </>}

      {edit && v && list && (
        <Ask title={edit.row ? `Change ${edit.row.name}` : `Add to ${list.label.toLowerCase()}`} go="Save" ready={v.name.trim() !== ''} onClose={() => setEdit(null)} run={() => api.saveOwnList(list.key, v).then(finish)}>
          <div className={s.one}>
            <TextField label="Name" required maxLength={60} value={v.name} onChange={(x) => put({ name: x })} hint={edit.row ? 'Old records show the new name too.' : undefined} />
            {list.flags.map((f) => (
              <Toggle key={f.id} label={f.label} hint={f.hint} value={v.flags.includes(f.id)} onChange={(on) => put({ flags: on ? [...v.flags, f.id] : v.flags.filter((x) => x !== f.id) })} />
            ))}
            {list.key === LEAVE && <>
              <TextField label="Working days a year" type="number" min={1} max={366} value={v.days} onChange={(x) => put({ days: x })} hint="Leave it empty for no yearly limit. Weekends and public holidays are not counted." />
              <Toggle label="Paid" value={v.paid} disabled={!!edit.row?.used} onChange={(x) => put({ paid: x })}
                hint={edit.row?.used ? 'People have already taken this leave, so this stays. Add another type if you need it different.' : 'Off: payroll takes these days from the salary.'} />
              <Toggle label="Needs a document" value={v.needs_document} onChange={(x) => put({ needs_document: x })} hint="For example a doctor's note." />
            </>}
          </div>
        </Ask>
      )}
    </div>
  )
}
