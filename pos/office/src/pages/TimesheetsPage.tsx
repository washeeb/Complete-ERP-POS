import {
  Button, DrawerBody, DrawerHeader, DrawerHeaderTitle, Field, Input, makeStyles, MessageBar, MessageBarActions, MessageBarBody, OverlayDrawer, SearchBox, Switch, Table, TableBody, TableCell, TableHeader,
  TableHeaderCell, TableRow, Text, tokens,
} from '@fluentui/react-components'
import { CheckmarkRegular, DismissRegular } from '@fluentui/react-icons'
import { useEffect, useState } from 'react'
import { api, type TimesheetDay, type TimesheetRow } from '../api'
import { Ask } from '../form/Ask'
import { Choose, TextField } from '../form/Fields'
import { DataTable, Pager } from '../list/DataTable'
import { ExportMenu } from '../list/ExportMenu'
import { Cards, PageHead, usePageStyles } from '../list/ListParts'
import { FilterChips, Filters, peopleFields } from '../list/PeopleFilters'
import { serialize, str, useQueryParams } from '../list/query'
import { useList } from '../list/useList'
import { day, END, Panel, ToneBadge, useProcStyles } from './ProcurementParts'

const KINDS = [{ id: 'in', label: 'Clock in' }, { id: 'out', label: 'Clock out' }]
const TONES: Record<string, string> = { waiting: 'warning', approved: 'success', refused: 'danger', covered: 'subtle', settled: 'subtle' }
const some = (n: number, one: string, many = `${one}s`) => `${n.toLocaleString('en-GB')} ${n === 1 ? one : many}`

const useStyles = makeStyles({
  drawer: { width: 'min(980px, 100vw)', maxWidth: '100vw' },
  sub: { display: 'block', fontSize: tokens.fontSizeBase200, fontWeight: tokens.fontWeightRegular, color: tokens.colorNeutralForeground3 },
})

type Deciding = { title: string; text: string; approve: boolean; days: { employee: string; date: string }[]; hours?: string }

/**
 * HR & payroll → Timesheets: hours from the clock against the plan (rota or weekly hours), for a month or any dates —
 * days, hours, lateness, absence, leave, overtime and missing clock-ins or -outs. Payroll pays only the overtime
 * approved here. A row opens that person day by day: approve or refuse a day's overtime, add a missing clock event or
 * cancel a wrong one, with the reason.
 */
export function TimesheetsPage() {
  const page = usePageStyles()
  const s = useProcStyles()
  const c = useStyles()
  const [params, set] = useQueryParams()
  const [refresh, setRefresh] = useState(0)
  const { data, loading, error } = useList(api.timesheets, serialize(params), refresh)
  const [q, setQ] = useState(str(params, 'q'))
  const [done, setDone] = useState('')
  const [failed, setFailed] = useState('')
  const [busy, setBusy] = useState(false)
  const [daily, setDaily] = useState(false)
  const [ask, setAsk] = useState<Deciding | null>(null)
  const [note, setNote] = useState('')
  const [hours, setHours] = useState('')
  const [add, setAdd] = useState({ kind: 'out', at: '', reason: '' })
  useEffect(() => {
    const t = setTimeout(() => { if (q !== str(params, 'q')) set({ q }) }, 300)
    return () => clearTimeout(t)
  }, [q]) // eslint-disable-line react-hooks/exhaustive-deps

  const fields = [...peopleFields(data?.filters), { key: 'check', label: 'Show only', options: data?.checks ?? [] }, { key: 'from', label: 'From', date: true }, { key: 'to', label: 'To', date: true }]
  const person = str(params, 'person') ? data?.person ?? null : null
  const { person: _, ...listed } = params
  const decide = (x: Deciding) => { setDone(''); setNote(''); setHours(x.hours ?? ''); setAsk(x) }
  const clock = (body: Record<string, unknown>) => {
    setBusy(true)
    setFailed('')
    setDone('')
    api.clock({ person: person?.id, ...body }).then((x) => { setDone(x.message); setAdd({ kind: 'out', at: '', reason: '' }); setRefresh((n) => n + 1) })
      .catch((e: unknown) => setFailed(e instanceof Error ? e.message : String(e))).finally(() => setBusy(false))
  }
  const waitingOf = (days: TimesheetDay[]) => days.filter((d) => d.overtime?.status === 'waiting')
  const t = data?.totals
  // Inside the open panel when there is one: a dialog beside it would leave the panel hidden from screen readers.
  const asking = ask && (
    <Ask title={ask.title} go={ask.approve ? 'Approve' : 'Refuse'} ready={ask.approve ? !ask.hours || Number(hours) > 0 : note.trim() !== ''} onClose={() => setAsk(null)}
      run={() => api.overtime({ approve: ask.approve, days: ask.days, note: note || null, ...(ask.approve && ask.hours ? { hours } : {}) }).then((x) => { setAsk(null); setDone(x.message); setRefresh((n) => n + 1) })}>
      <div className={s.one}>
        <Text>{ask.text}</Text>
        {ask.approve && ask.hours && <TextField label="Hours to pay" required type="number" min={0} max={Number(ask.hours)} step="any" hint="Fewer than worked is possible." value={hours} onChange={setHours} />}
        <TextField label={ask.approve ? 'Note' : 'Why'} required={!ask.approve} maxLength={255} value={note} onChange={setNote} />
      </div>
    </Ask>
  )
  return (
    <div className={page.page}>
      <PageHead title="Timesheets" hint="Hours from clock-ins, against the rota or the weekly hours. Payroll pays only the overtime approved here." />
      <div className={s.bar} style={{ alignItems: 'flex-end' }}>
        <SearchBox className={s.search} placeholder="Name or number" value={q} onChange={(_, d) => setQ(d.value)} aria-label="Search timesheets" />
        <Field label="Month"><Input type="month" value={str(params, 'month') || data?.month || ''} onChange={(_, d) => d.value && set({ month: d.value, from: '', to: '' })} /></Field>
        <Filters fields={fields} params={params} set={set} />
        <span className={s.grow} />
        <Switch label="Export day by day" checked={daily} onChange={(_, d) => setDaily(d.checked)} />
        <ExportMenu url="/office-api/timesheets/export" query={serialize({ ...listed, ...(daily ? { daily: '1' } : {}) })} total={data?.total ?? null} />
      </div>
      {error && <MessageBar intent="error" style={{ marginBottom: 12 }}><MessageBarBody>{error}</MessageBarBody></MessageBar>}
      {done && !person && <MessageBar intent="success" style={{ marginBottom: 12 }}><MessageBarBody>{done}</MessageBarBody></MessageBar>}
      <FilterChips fields={fields} params={params} set={set} />
      {t && <Cards items={[
        { label: 'People', value: (data?.total ?? 0).toLocaleString('en-GB') },
        { label: 'Hours worked', value: t.hours },
        { label: 'Overtime to approve', value: t.waiting, tone: t.waiting_days ? 'var(--zx-warn)' : undefined, onOpen: t.waiting_days ? () => set({ check: 'waiting' }) : undefined },
        { label: 'Days late', value: t.late_days.toLocaleString('en-GB'), onOpen: t.late_days ? () => set({ check: 'late' }) : undefined },
        { label: 'Days absent', value: t.absent_days.toLocaleString('en-GB'), onOpen: t.absent_days ? () => set({ check: 'absent' }) : undefined },
        { label: 'Clock-ins or -outs missing', value: t.missing.toLocaleString('en-GB'), tone: t.missing ? 'var(--zx-bad)' : undefined, onOpen: t.missing ? () => set({ check: 'missing' }) : undefined },
      ]} />}
      {data && data.waiting.length > 0 && (
        <MessageBar intent="warning" style={{ marginBottom: 12 }}>
          <MessageBarBody>{some(data.waiting.length, 'day')} of overtime in this list {data.waiting.length === 1 ? 'waits' : 'wait'} for approval.</MessageBarBody>
          <MessageBarActions><Button size="small" onClick={() => decide({ title: 'Approve all this overtime?', approve: true, days: data.waiting,
            text: `${some(data.waiting.length, 'day')} of the people in this list. Payroll then pays the hours worked.` })}>Approve all in this list</Button></MessageBarActions>
        </MessageBar>
      )}
      {data && data.unlinked > 0 && <Text block size={200} className={s.muted} style={{ marginBottom: 8 }}>
        {some(data.unlinked, 'employee has', 'employees have')} no sign-in and no clock-in number, so they cannot clock in and are not listed. Give them either on the employee.</Text>}
      <DataTable<TimesheetRow> label="Timesheets" rows={data?.rows ?? []} sort={data?.sort ?? 'name'} dir={data?.dir ?? 'asc'} loading={loading} empty="Nobody matches." onSort={(sort, dir) => set({ sort, dir })}
        onOpen={(r) => { setDone(''); setFailed(''); set({ person: r.id }) }}
        columns={[
          { key: 'name', label: 'Employee', sort: 'name', render: (r) => <>{r.name}<Text size={200} block className={s.muted}>{[r.branch, r.department, r.left && 'left', r.on_duty && `at work since ${r.on_duty}`].filter(Boolean).join(' · ')}</Text></> },
          { key: 'days', label: 'Days', sort: 'days', end: true, render: (r) => r.days },
          { key: 'hours', label: 'Hours', sort: 'hours', end: true, render: (r) => <>{r.hours}{r.planned !== null && <Text size={200} block className={s.muted}>of {r.planned}</Text>}</> },
          { key: 'late', label: 'Late', sort: 'late', end: true, render: (r) => (r.late_days ? <>{some(r.late_days, 'day')}<Text size={200} block className={s.muted}>{r.late_minutes} min</Text></> : '—') },
          { key: 'absent', label: 'Absent', sort: 'absent', end: true, render: (r) => (r.absent_days ? some(r.absent_days, 'day') : '—') },
          { key: 'leave', label: 'On leave', end: true, render: (r) => (r.leave_days ? some(r.leave_days, 'day') : '—') },
          { key: 'overtime', label: 'Overtime', sort: 'overtime', end: true, render: (r) => (Number(r.overtime) ? <>{r.overtime}<Text size={200} block className={s.muted}>{r.overtime_paid ? `${r.approved} approved` : 'not paid'}</Text></> : '—') },
          { key: 'waiting', label: 'To approve', sort: 'waiting', end: true, render: (r) => (Number(r.waiting) ? <Text weight="semibold" style={{ color: 'var(--zx-warn)' }}>{r.waiting}</Text> : '—') },
          { key: 'missing', label: 'Missing', end: true, render: (r) => (r.missing ? <Text style={{ color: 'var(--zx-bad)' }}>{r.missing}</Text> : '—') },
        ]} />
      {data && <Pager page={data.page} per={data.per} total={data.total} options={[10, 25, 50, 100]} onPage={(p) => set({ page: String(p) })} onPer={(n) => set({ per: String(n) })} />}

      <OverlayDrawer open={!!person} position="end" className={c.drawer} onOpenChange={(_, d) => !d.open && set({ person: '' })}>
        <DrawerHeader>
          <DrawerHeaderTitle action={<Button appearance="subtle" aria-label="Close" icon={<DismissRegular />} onClick={() => set({ person: '' })} />}>
            {person?.name}
            {data && person && <span className={c.sub}>{person.branch} · {day(data.from)} to {day(data.to)} · overtime after {person.day_hours} hours a day</span>}
          </DrawerHeaderTitle>
        </DrawerHeader>
        <DrawerBody>
          {person && (
            <div style={{ paddingBottom: 20 }}>
              {failed && <MessageBar intent="error" style={{ marginBottom: 12 }}><MessageBarBody>{failed}</MessageBarBody></MessageBar>}
              {done && <MessageBar intent="success" style={{ marginBottom: 12 }}><MessageBarBody>{done}</MessageBarBody></MessageBar>}
              {person.mine && <MessageBar intent="info" style={{ marginBottom: 12 }}><MessageBarBody>These are your own hours: someone else decides on your overtime.</MessageBarBody></MessageBar>}
              <Panel title="Day by day" actions={!person.mine && waitingOf(person.days).length > 1 ? <Button size="small" icon={<CheckmarkRegular />} onClick={() => decide({ title: `Approve all overtime of ${person.name}?`, approve: true,
                days: waitingOf(person.days).map((d) => ({ employee: person.id, date: d.date })), text: `${some(waitingOf(person.days).length, 'day')}, with the hours worked.` })}>Approve all</Button> : undefined}>
                <Table size="small" aria-label="Day by day" style={{ minWidth: 760 }}>
                  <TableHeader><TableRow><TableHeaderCell style={{ width: 110 }}>Day</TableHeaderCell><TableHeaderCell>Plan</TableHeaderCell><TableHeaderCell>In and out</TableHeaderCell>
                    <TableHeaderCell button={END} style={{ width: 70 }}>Hours</TableHeaderCell><TableHeaderCell style={{ width: 270 }}>Overtime</TableHeaderCell></TableRow></TableHeader>
                  <TableBody>
                    {person.days.length === 0 && <TableRow><TableCell colSpan={5}><Text className={s.muted}>Nothing planned and no clock-ins in these days.</Text></TableCell></TableRow>}
                    {person.days.map((d) => (
                      <TableRow key={d.date}>
                        <TableCell>{new Date(`${d.date}T00:00:00`).toLocaleDateString('en-GB', { weekday: 'short', day: 'numeric', month: 'short' })}</TableCell>
                        <TableCell>{d.plan ?? '—'}</TableCell>
                        <TableCell>{d.times}{d.notes.length > 0 && <Text size={200} block style={{ color: d.problem ? 'var(--zx-bad)' : tokens.colorNeutralForeground3 }}>{d.notes.join(' · ')}</Text>}</TableCell>
                        <TableCell className={s.end}>{d.hours}</TableCell>
                        <TableCell>{d.overtime && (
                          <div className={s.actions} style={{ alignItems: 'center', padding: '4px 0' }}>
                            <Text>{d.overtime.hours}</Text><ToneBadge tone={TONES[d.overtime.status]} label={d.overtime.status === 'approved' && d.overtime.approved !== d.overtime.hours ? `${d.overtime.approved} approved` : d.overtime.status_label} />
                            {!person.mine && d.overtime.can_decide && d.overtime.status !== 'approved' && <Button size="small" onClick={() => decide({ title: 'Approve overtime', approve: true, hours: d.overtime!.hours,
                              days: [{ employee: person.id, date: d.date }], text: `${person.name}, ${day(d.date)}: ${d.overtime!.hours} hours. ${d.overtime!.kind}.` })}>Approve</Button>}
                            {!person.mine && d.overtime.can_decide && d.overtime.status !== 'refused' && <Button size="small" appearance="subtle" onClick={() => decide({ title: 'Refuse overtime', approve: false,
                              days: [{ employee: person.id, date: d.date }], text: `${person.name}, ${day(d.date)}: ${d.overtime!.hours} hours will not be paid.` })}>Refuse</Button>}
                            {(d.overtime.by || d.overtime.paid) && <Text size={200} className={s.muted}>{[d.overtime.by, d.overtime.note, d.overtime.paid && `paid with ${d.overtime.paid}`].filter(Boolean).join(' · ')}</Text>}
                          </div>
                        )}</TableCell>
                      </TableRow>
                    ))}
                  </TableBody>
                </Table>
              </Panel>
              <Panel title="Clock events" about="Nothing is erased: a wrong one is cancelled and stays on record.">
                <div className={s.bar} style={{ alignItems: 'flex-end' }}>
                  <Choose label="Add" required options={KINDS} value={add.kind} onChange={(x) => setAdd({ ...add, kind: x })} />
                  <TextField label="When" type="datetime-local" value={add.at} onChange={(x) => setAdd({ ...add, at: x })} />
                  <TextField label="Reason (needed to add or cancel)" maxLength={255} value={add.reason} onChange={(x) => setAdd({ ...add, reason: x })} />
                  <Button appearance="primary" disabled={busy || !add.at || add.reason.trim() === ''} onClick={() => clock({ action: 'add', kind: add.kind, at: add.at, reason: add.reason })}>Add</Button>
                </div>
                <Table size="small" aria-label="Clock events" style={{ minWidth: 620 }}>
                  <TableHeader><TableRow><TableHeaderCell>When</TableHeaderCell><TableHeaderCell>In / out</TableHeaderCell><TableHeaderCell>How</TableHeaderCell><TableHeaderCell>Note</TableHeaderCell><TableHeaderCell /></TableRow></TableHeader>
                  <TableBody>
                    {person.events.length === 0 && <TableRow><TableCell colSpan={5}><Text className={s.muted}>No clock events in these days.</Text></TableCell></TableRow>}
                    {person.events.map((e) => (
                      <TableRow key={e.id} style={e.voided || e.is_void ? { opacity: 0.5, textDecoration: 'line-through' } : undefined}>
                        <TableCell>{e.at}</TableCell><TableCell>{e.is_void ? `cancels ${e.kind}` : e.kind}</TableCell><TableCell>{e.source}{e.by ? ` · ${e.by}` : ''}</TableCell><TableCell>{e.reason ?? ''}</TableCell>
                        <TableCell>{!e.voided && !e.is_void && <Button size="small" appearance="subtle" disabled={busy || add.reason.trim() === ''} title="Give the reason above first"
                          onClick={() => clock({ action: 'void', event: e.id, reason: add.reason })}>Cancel</Button>}</TableCell>
                      </TableRow>
                    ))}
                  </TableBody>
                </Table>
              </Panel>
              {asking}
            </div>
          )}
        </DrawerBody>
      </OverlayDrawer>
      {!person && asking}
    </div>
  )
}
