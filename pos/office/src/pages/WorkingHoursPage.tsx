import { Badge, Button, Field, Menu, MenuItem, MenuList, MenuPopover, MenuTrigger, MessageBar, MessageBarBody, Radio, RadioGroup, Spinner, Tab, Table, TableBody, TableCell, TableHeader, TableHeaderCell, TableRow, TabList, Text } from '@fluentui/react-components'
import { AddRegular, ChevronLeftRegular, ChevronRightRegular, MoreHorizontalRegular } from '@fluentui/react-icons'
import { useState } from 'react'
import { api, type WorkingHoursData, type WorkRules, type WorkShiftRow, type WorkWeekRow } from '../api'
import { Ask } from '../form/Ask'
import { Choose, ChooseMany, TextField, Toggle, useFieldStyles } from '../form/Fields'
import { SaveBar } from '../form/SaveBar'
import { PageHead, usePageStyles } from '../list/ListParts'
import { serialize, str, useQueryParams } from '../list/query'
import { useList } from '../list/useList'
import { day, END, Panel, useProcStyles } from './ProcurementParts'

const DAYS = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday']
const TABS: [string, string][] = [['', 'Shifts'], ['weeks', 'Weekly hours'], ['holidays', 'Public holidays'], ['rules', 'Lateness and overtime']]

type ShiftForm = { id: string | null; name: string; colour: string; starts_at: string; ends_at: string; break_minutes: string; from: string }
type WeekForm = { id: string | null; name: string; days: Record<string, string>; from: string }
type Archiving = { kind: 'shift' | 'week'; id: string; name: string; blockers: string[]; restore: boolean }

/**
 * HR & payroll → Working hours: the shifts, the fixed weeks and who works them, the public holidays, and what happens
 * with lateness, absence and overtime. Changed times count from a date, so earlier days keep the hours they had.
 */
export function WorkingHoursPage() {
  const page = usePageStyles()
  const s = useProcStyles()
  const [params, set] = useQueryParams()
  const [refresh, setRefresh] = useState(0)
  const tab = TABS.some(([k]) => k === str(params, 'tab')) ? str(params, 'tab') : ''
  const { data, error } = useList(api.workingHours, serialize({ year: str(params, 'year') }), refresh)
  const [done, setDone] = useState('')
  const [shift, setShift] = useState<ShiftForm | null>(null)
  const [week, setWeek] = useState<WeekForm | null>(null)
  const [give, setGive] = useState<{ week: string; people: string[]; departments: string[]; from: string } | null>(null)
  const [holiday, setHoliday] = useState<{ date: string; name: string; is_holiday: boolean; fixed: boolean } | null>(null)
  const [archiving, setArchiving] = useState<Archiving | null>(null)
  const [why, setWhy] = useState('')

  if (!data) return <div className={page.page}>{error ? <MessageBar intent="error"><MessageBarBody>{error}</MessageBarBody></MessageBar> : <Spinner label="Opening the working hours…" />}</div>
  const finish = (x: { message: string }) => { setShift(null); setWeek(null); setGive(null); setHoliday(null); setArchiving(null); setDone(x.message); setRefresh((n) => n + 1) }
  const open = (fn: () => void) => { setDone(''); setWhy(''); fn() }
  const inUse = data.shifts.filter((x) => !x.archived)
  const shiftChoices = inUse.map((x) => ({ id: x.id, label: `${x.name} (${x.starts_at}–${x.ends_at})` }))
  const editShift = (x: WorkShiftRow) => open(() => setShift({ id: x.id, name: x.name, colour: x.colour, starts_at: x.starts_at, ends_at: x.ends_at, break_minutes: String(x.break_minutes), from: data.today }))
  const editWeek = (x: WorkWeekRow) => open(() => setWeek({ id: x.id, name: x.name, days: Object.fromEntries(DAYS.map((_, i) => [String(i + 1), x.days[String(i + 1)] ?? ''])), from: data.today }))
  const more = (kind: 'shift' | 'week', x: WorkShiftRow | WorkWeekRow) => (
    <Menu><MenuTrigger disableButtonEnhancement><Button size="small" appearance="subtle" icon={<MoreHorizontalRegular />} aria-label={`Act on ${x.name}`} /></MenuTrigger>
      <MenuPopover><MenuList>
        {!x.archived && <MenuItem onClick={() => (kind === 'shift' ? editShift(x as WorkShiftRow) : editWeek(x as WorkWeekRow))}>Change</MenuItem>}
        {x.can_archive && <MenuItem onClick={() => open(() => setArchiving({ kind, id: x.id, name: x.name, blockers: x.archive_blockers, restore: false }))}>Archive</MenuItem>}
        {x.can_restore && <MenuItem onClick={() => open(() => setArchiving({ kind, id: x.id, name: x.name, blockers: [], restore: true }))}>Restore</MenuItem>}
      </MenuList></MenuPopover></Menu>
  )
  return (
    <div className={page.page}>
      <PageHead title="Working hours" hint="Shifts, weekly hours, public holidays, and what happens with lateness and overtime." />
      <TabList selectedValue={tab} onTabSelect={(_, d) => { setDone(''); set({ tab: String(d.value) }) }} style={{ marginBottom: 12, flexWrap: 'wrap' }}>
        {TABS.map(([k, l]) => <Tab key={k || 'shifts'} value={k}>{l}</Tab>)}
      </TabList>
      {error && <MessageBar intent="error" style={{ marginBottom: 12 }}><MessageBarBody>{error}</MessageBarBody></MessageBar>}
      {done && <MessageBar intent="success" style={{ marginBottom: 12 }}><MessageBarBody>{done}</MessageBarBody></MessageBar>}

      {tab === '' && (
        <Panel title="Shifts" about="When people start and finish. A shift that ends earlier than it starts runs past midnight. The break is not paid and is taken off when someone worked six hours or more."
          actions={<Button appearance="primary" icon={<AddRegular />} onClick={() => open(() => setShift({ id: null, name: '', colour: 'brand', starts_at: '', ends_at: '', break_minutes: '0', from: '' }))}>New shift</Button>}>
          <Table size="small" aria-label="Shifts" style={{ minWidth: 560 }}>
            <TableHeader><TableRow><TableHeaderCell>Shift</TableHeaderCell><TableHeaderCell>Times</TableHeaderCell><TableHeaderCell button={END}>Break</TableHeaderCell><TableHeaderCell button={END}>Hours</TableHeaderCell><TableHeaderCell style={{ width: 60 }} /></TableRow></TableHeader>
            <TableBody>
              {data.shifts.length === 0 && <TableRow><TableCell colSpan={5}><Text className={s.muted}>No shifts yet. Start with the one most people work.</Text></TableCell></TableRow>}
              {data.shifts.map((x) => (
                <TableRow key={x.id} style={x.archived ? { opacity: 0.6 } : undefined}>
                  <TableCell><Badge appearance="tint" color={x.colour as 'brand'}>{x.name}</Badge>{x.archived && <Text size={200} className={s.muted}> {x.archived_note}</Text>}</TableCell>
                  <TableCell>{x.starts_at}–{x.ends_at}{x.later && <Text size={200} block className={s.muted}>{x.later}</Text>}</TableCell>
                  <TableCell className={s.end}>{x.break_minutes ? `${x.break_minutes} min` : '—'}</TableCell><TableCell className={s.end}>{x.hours}</TableCell><TableCell>{more('shift', x)}</TableCell>
                </TableRow>
              ))}
            </TableBody>
          </Table>
        </Panel>
      )}

      {tab === 'weeks' && (
        <Panel title="Weekly hours" about="For people who work the same days each week. A person's own hours come before their department's, and the rota comes before both. Someone with neither is never late or absent; only their hours are counted."
          actions={<div className={s.actions}>
            <Button disabled={!data.weeks.some((x) => !x.archived)} onClick={() => open(() => setGive({ week: '', people: [], departments: [], from: data.today }))}>Who works them</Button>
            <Button appearance="primary" icon={<AddRegular />} disabled={!inUse.length} onClick={() => open(() => setWeek({ id: null, name: '', days: {}, from: '' }))}>New weekly hours</Button></div>}>
          <Table size="small" aria-label="Weekly hours" style={{ minWidth: 640 }}>
            <TableHeader><TableRow><TableHeaderCell>Name</TableHeaderCell><TableHeaderCell>Days</TableHeaderCell><TableHeaderCell>Who works them</TableHeaderCell><TableHeaderCell style={{ width: 60 }} /></TableRow></TableHeader>
            <TableBody>
              {data.weeks.length === 0 && <TableRow><TableCell colSpan={4}><Text className={s.muted}>{inUse.length ? 'No weekly hours yet.' : 'Add a shift first.'}</Text></TableCell></TableRow>}
              {data.weeks.map((x) => (
                <TableRow key={x.id} style={x.archived ? { opacity: 0.6 } : undefined}>
                  <TableCell><Text weight="semibold">{x.name}</Text>{x.archived && <Text size={200} block className={s.muted}>{x.archived_note}</Text>}</TableCell>
                  <TableCell>{x.summary}{x.later && <Text size={200} block className={s.muted}>{x.later}</Text>}</TableCell>
                  <TableCell>{x.who.length ? `${x.who.slice(0, 8).join(', ')}${x.who.length > 8 ? ` and ${x.who.length - 8} more` : ''}` : <Text className={s.muted}>Nobody yet</Text>}</TableCell><TableCell>{more('week', x)}</TableCell>
                </TableRow>
              ))}
            </TableBody>
          </Table>
          {data.without > 0 && <Text block size={200} className={s.muted} style={{ marginTop: 10 }}>{data.without === 1 ? '1 employee has' : `${data.without} employees have`} no weekly hours. That is fine for people on the rota.</Text>}
        </Panel>
      )}

      {tab === 'holidays' && (
        <Panel title={`Public holidays ${data.year}`} about="Nobody is absent on a holiday unless the rota puts them on a shift, and leave does not use one up. Add Eid when the date is announced, and change a day the government moves."
          actions={<div className={s.actions}>
            <Button icon={<ChevronLeftRegular />} aria-label="The year before" onClick={() => set({ year: String(data.year - 1) })} /><Button icon={<ChevronRightRegular />} aria-label="The year after" onClick={() => set({ year: String(data.year + 1) })} />
            <Button appearance="primary" icon={<AddRegular />} onClick={() => open(() => setHoliday({ date: '', name: '', is_holiday: true, fixed: false }))}>Add a holiday</Button></div>}>
          <Table size="small" aria-label="Public holidays" style={{ minWidth: 480 }}>
            <TableBody>
              {data.holidays.map((h) => (
                <TableRow key={h.date}>
                  <TableCell style={{ width: 170 }}>{new Date(`${h.date}T00:00:00`).toLocaleDateString('en-GB', { weekday: 'short', day: 'numeric', month: 'long' })}</TableCell>
                  <TableCell>{h.is_holiday ? h.name : <Text className={s.muted}>{h.name}: worked as usual</Text>}</TableCell>
                  <TableCell style={{ textAlign: 'right' }}>
                    {h.is_holiday && <Button size="small" appearance="subtle" onClick={() => open(() => setHoliday({ date: h.date, name: h.name, is_holiday: true, fixed: true }))}>Rename</Button>}
                    <Button size="small" appearance="subtle" onClick={() => { setDone(''); void api.saveHoliday({ date: h.date, name: h.name, is_holiday: !h.is_holiday }).then(finish) }}>{h.is_holiday ? 'Not a holiday here' : 'Make it a holiday'}</Button>
                  </TableCell>
                </TableRow>
              ))}
            </TableBody>
          </Table>
        </Panel>
      )}

      {tab === 'rules' && <Rules key={JSON.stringify(data.rules)} data={data} onSaved={finish} />}

      {shift && (
        <Ask title={shift.id ? 'Change the shift' : 'New shift'} go="Save" width={560} ready={shift.name.trim() !== '' && !!shift.starts_at && !!shift.ends_at} onClose={() => setShift(null)}
          run={() => api.saveWorkShift(shift.id, { ...shift, break_minutes: Number(shift.break_minutes || 0), from: shift.from || null }).then(finish)}>
          <div className={s.one}>
            <TextField label="Name" required maxLength={60} placeholder="Morning" value={shift.name} onChange={(x) => setShift({ ...shift, name: x })} />
            <div className={s.grid} style={{ gridTemplateColumns: 'repeat(3, minmax(0, 1fr))' }}>
              <TextField label="Starts" required type="time" value={shift.starts_at} onChange={(x) => setShift({ ...shift, starts_at: x })} />
              <TextField label="Ends" required type="time" value={shift.ends_at} onChange={(x) => setShift({ ...shift, ends_at: x })} />
              <TextField label="Break (minutes)" type="number" min={0} max={480} value={shift.break_minutes} onChange={(x) => setShift({ ...shift, break_minutes: x })} />
            </div>
            {shift.starts_at && shift.ends_at && shift.ends_at <= shift.starts_at && <Text size={200} className={s.muted}>It ends the next day.</Text>}
            <Choose label="Colour on the rota" required options={data.colours} value={shift.colour} onChange={(x) => setShift({ ...shift, colour: x })} />
            {shift.id && <TextField label="New times count from" type="date" hint="Days before this keep the times they had." value={shift.from} onChange={(x) => setShift({ ...shift, from: x })} />}
          </div>
        </Ask>
      )}
      {week && (
        <Ask title={week.id ? 'Change the weekly hours' : 'New weekly hours'} go="Save" width={560} ready={week.name.trim() !== '' && Object.values(week.days).some(Boolean)} onClose={() => setWeek(null)}
          run={() => api.saveWorkWeek(week.id, { name: week.name, days: Object.fromEntries(DAYS.map((_, i) => [i + 1, week.days[String(i + 1)] || null])), from: week.from || null }).then(finish)}>
          <div className={s.one}>
            <TextField label="Name" required maxLength={60} placeholder="Monday to Friday" value={week.name} onChange={(x) => setWeek({ ...week, name: x })} />
            {DAYS.map((d, i) => <Choose key={d} label={d} options={shiftChoices} placeholder="Day off" value={week.days[String(i + 1)] ?? ''}
              onChange={(x) => setWeek((o) => (o ? { ...o, days: { ...o.days, [String(i + 1)]: x } } : o))} />)}
            <Button size="small" appearance="subtle" style={{ justifySelf: 'start' }} disabled={!week.days['1']} onClick={() => setWeek({ ...week, days: { ...week.days, 2: week.days['1'], 3: week.days['1'], 4: week.days['1'], 5: week.days['1'] } })}>Monday's shift up to Friday</Button>
            {week.id && <TextField label="New days count from" type="date" hint="Days before this keep the hours they had." value={week.from} onChange={(x) => setWeek({ ...week, from: x })} />}
          </div>
        </Ask>
      )}
      {give && (
        <Ask title="Who works these hours" go="Save" width={560} ready={!!give.from && give.people.length + give.departments.length > 0} onClose={() => setGive(null)} run={() => api.assignWorkWeek({ ...give, week: give.week || null }).then(finish)}>
          <div className={s.one}>
            <Choose label="Weekly hours" options={data.weeks.filter((x) => !x.archived).map((x) => ({ id: x.id, label: x.name }))} value={give.week} placeholder="None of their own" hint="None: a person follows their department again." onChange={(x) => setGive({ ...give, week: x })} />
            <ChooseMany label="Departments" options={data.departments} value={give.departments} onChange={(x) => setGive({ ...give, departments: x })} />
            <ChooseMany label="People" options={data.people} value={give.people} onChange={(x) => setGive({ ...give, people: x })} />
            <TextField label="From" required type="date" hint="Lateness and absence count from this day." value={give.from} onChange={(x) => setGive({ ...give, from: x })} />
          </div>
        </Ask>
      )}
      {holiday && (
        <Ask title={holiday.fixed ? `Rename ${day(holiday.date)}` : 'Add a holiday'} go="Save" ready={!!holiday.date && holiday.name.trim() !== ''} onClose={() => setHoliday(null)}
          run={() => api.saveHoliday({ date: holiday.date, name: holiday.name, is_holiday: true }).then(finish)}>
          <div className={s.one}>
            {!holiday.fixed && <TextField label="Day" required type="date" value={holiday.date} onChange={(x) => setHoliday({ ...holiday, date: x })} />}
            <TextField label="Name" required maxLength={80} placeholder="Eid al-Fitr" value={holiday.name} onChange={(x) => setHoliday({ ...holiday, name: x })} />
          </div>
        </Ask>
      )}
      {archiving && (
        <Ask title={`${archiving.restore ? 'Restore' : 'Archive'} ${archiving.name}?`} go={archiving.restore ? 'Restore' : 'Archive'} ready={archiving.restore || (why.trim().length >= 3 && archiving.blockers.length === 0)} onClose={() => setArchiving(null)}
          run={() => api.archiveWorkTime(archiving.kind, archiving.id, archiving.restore, why).then(finish)}>
          {archiving.restore ? <Text>It comes back into the lists.</Text> : (
            <div className={s.one}>
              {archiving.blockers.length > 0 && <Text>It cannot be archived yet. {archiving.blockers.join(' ')}</Text>}
              <Text>It leaves the lists people choose from. Days already worked keep it.</Text>
              <TextField label="Why" required maxLength={255} value={why} onChange={setWhy} />
            </div>
          )}
        </Ask>
      )}
    </div>
  )
}

/** What happens with lateness, absence and overtime. */
function Rules({ data, onSaved }: { data: WorkingHoursData; onSaved: (x: { message: string }) => void }) {
  const f = useFieldStyles()
  const [v, setV] = useState<WorkRules>(data.rules)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const put = <K extends keyof WorkRules>(k: K) => (x: WorkRules[K]) => setV((o) => ({ ...o, [k]: x }))
  const modes = (label: string, k: 'late_mode' | 'absent_mode') => (
    <Field label={label}><RadioGroup value={v[k]} onChange={(_, d) => put(k)(d.value)}>{data.modes.map((m) => <Radio key={m.id} value={m.id} label={m.label} />)}</RadioGroup></Field>
  )
  return (
    <>
      <Panel title="Lateness and absence" about="Deductions come off the basic salary for the minutes missed. Check that your contracts allow them before you switch them on.">
        <div className={f.grid}>
          <TextField label="Grace period (minutes)" type="number" min={0} max={240} hint="Later than this counts as late, from the start of the shift." value={v.grace_minutes} onChange={put('grace_minutes')} />
          {modes('When someone is late', 'late_mode')}
          {modes('When someone is absent', 'absent_mode')}
        </div>
      </Panel>
      <Panel title="Overtime" about="A manager approves overtime under Timesheets; payroll pays only what was approved. Each person's normal rate and daily hours are on the employee and in the tax and SSNIT rules.">
        <div className={f.grid}>
          <TextField label="Ignore less than (minutes a day)" type="number" min={0} max={240} value={v.minimum_overtime_minutes} onChange={put('minimum_overtime_minutes')} />
          <TextField label="Hours a week before overtime" type="number" min={1} max={168} placeholder="No weekly limit" hint="Besides the daily hours." value={v.weekly_hours} onChange={put('weekly_hours')} />
          <Toggle label="Time before the shift counts" hint="Off: hours start with the shift, however early someone clocks in." value={v.count_early} onChange={put('count_early')} />
          <Toggle label="Work on a day off is all overtime" value={v.rest_day_overtime} onChange={put('rest_day_overtime')} />
          <TextField label="Rate on a day off" type="number" min={1} max={5} step="any" placeholder="The person's normal rate" hint="Times the hourly pay, for example 2." value={v.rest_rate} onChange={put('rest_rate')} />
          <span />
          <Toggle label="Work on a public holiday is all overtime" hint="Off: only the hours beyond the normal day." value={v.holiday_overtime} onChange={put('holiday_overtime')} />
          <TextField label="Rate on a public holiday" type="number" min={1} max={5} step="any" placeholder="The person's normal rate" value={v.holiday_rate} onChange={put('holiday_rate')} />
        </div>
      </Panel>
      {error && <MessageBar intent="error" style={{ marginBottom: 12 }}><MessageBarBody>{error}</MessageBarBody></MessageBar>}
      <SaveBar value={v}>
        <Button appearance="primary" disabled={busy} data-save onClick={() => {
          setBusy(true)
          setError('')
          api.saveWorkRules({ ...v, rest_rate: v.rest_rate || null, holiday_rate: v.holiday_rate || null, weekly_hours: v.weekly_hours || null }).then(onSaved)
            .catch((e: unknown) => setError(e instanceof Error ? e.message : String(e))).finally(() => setBusy(false))
        }}>{busy ? 'Saving…' : 'Save'}</Button>
      </SaveBar>
    </>
  )
}
