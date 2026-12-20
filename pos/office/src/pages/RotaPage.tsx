import { Badge, Button, Dropdown, makeStyles, mergeClasses, MessageBar, MessageBarBody, Option, Spinner, Text, tokens, Tooltip } from '@fluentui/react-components'
import { CalendarCheckmarkRegular, ChevronLeftRegular, ChevronRightRegular, CopyRegular, SettingsRegular, WarningRegular } from '@fluentui/react-icons'
import { useState } from 'react'
import { api, type RotaCell } from '../api'
import { Ask } from '../form/Ask'
import { ExportMenu } from '../list/ExportMenu'
import { PageHead, usePageStyles } from '../list/ListParts'
import { FilterChips, Filters } from '../list/PeopleFilters'
import { serialize, useQueryParams } from '../list/query'
import { useList } from '../list/useList'
import { navigate } from '../nav'
import { edgeBottom } from '../shell/edgeBar'
import { useProcStyles } from './ProcurementParts'

const useStyles = makeStyles({
  wrap: { overflowX: 'auto', backgroundColor: tokens.colorNeutralBackground1, borderRadius: tokens.borderRadiusXLarge, border: `1px solid ${tokens.colorNeutralStroke2}`, boxShadow: tokens.shadow4, marginBottom: '14px' },
  table: { width: '100%', minWidth: '980px', borderCollapse: 'collapse', tableLayout: 'fixed' },
  head: { padding: '8px 6px', textAlign: 'center', verticalAlign: 'top', backgroundColor: tokens.colorNeutralBackground2, borderBottom: `1px solid ${tokens.colorNeutralStroke2}` },
  who: { width: '190px', textAlign: 'start', paddingInlineStart: '12px', position: 'sticky', insetInlineStart: 0, zIndex: 1, backgroundColor: tokens.colorNeutralBackground1, borderRight: `1px solid ${tokens.colorNeutralStroke2}`, '@media (max-width: 760px)': { width: '130px' } },
  whoHead: { backgroundColor: tokens.colorNeutralBackground2 },
  hours: { width: '70px', textAlign: 'right', paddingInlineEnd: '12px', fontVariantNumeric: 'tabular-nums' },
  today: { boxShadow: `inset 0 3px 0 ${tokens.colorBrandStroke1}` },
  row: { borderBottom: `1px solid ${tokens.colorNeutralStroke2}` },
  cell: { padding: '4px' },
  pick: { width: '100%', minHeight: '52px', padding: '5px 7px', display: 'flex', flexDirection: 'column', gap: '1px', alignItems: 'flex-start', justifyContent: 'center', font: 'inherit', textAlign: 'start', cursor: 'pointer',
    color: tokens.colorNeutralForeground1, backgroundColor: 'transparent', borderRadius: tokens.borderRadiusMedium, border: `1px dashed ${tokens.colorNeutralStroke2}`, overflowWrap: 'anywhere',
    ':hover': { backgroundColor: tokens.colorNeutralBackground1Hover }, ':focus-visible': { outline: `2px solid ${tokens.colorStrokeFocus2}` } },
  set: { border: `1px solid ${tokens.colorNeutralStroke2}` },
  shift: { borderInlineStartWidth: '4px' },
  off: { color: tokens.colorNeutralForeground3 },
  picked: { outline: `2px solid ${tokens.colorBrandStroke1}`, outlineOffset: '-1px', backgroundColor: tokens.colorBrandBackground2 },
  plain: { font: 'inherit', color: 'inherit', background: 'none', border: 'none', padding: 0, cursor: 'pointer', textAlign: 'inherit', ':hover': { textDecorationLine: 'underline' }, ':focus-visible': { outline: `2px solid ${tokens.colorStrokeFocus2}` } },
  bar: { ...edgeBottom, display: 'flex', alignItems: 'center', gap: '8px', flexWrap: 'wrap' },
})

const COLOUR: Record<string, string> = {
  brand: tokens.colorBrandStroke1, success: tokens.colorPaletteGreenBorderActive, warning: tokens.colorPaletteMarigoldBorderActive, danger: tokens.colorPaletteRedBorderActive,
  important: tokens.colorNeutralForeground1, informative: tokens.colorNeutralStroke1,
}

/**
 * HR & payroll → Rota: a branch's week, one row a person. Pick days (a cell, a whole person or a whole day) and give
 * them a shift or a day off; days not on the rota follow the person's weekly hours, shown with a dashed line. Copy the
 * week before, then Publish: from then staff see it and lateness counts against it.
 */
export function RotaPage() {
  const page = usePageStyles()
  const s = useProcStyles()
  const c = useStyles()
  const [params, set] = useQueryParams()
  const [refresh, setRefresh] = useState(0)
  const { data, loading, error } = useList(api.rota, serialize(params), refresh)
  const [picked, setPicked] = useState<ReadonlySet<string>>(new Set())
  const [done, setDone] = useState('')
  const [failed, setFailed] = useState('')
  const [busy, setBusy] = useState(false)
  const [publish, setPublish] = useState(false)

  if (!data) return <div className={page.page}>{error ? <MessageBar intent="error"><MessageBarBody>{error}</MessageBarBody></MessageBar> : <Spinner label="Opening the rota…" />}</div>
  const fields = [{ key: 'department', label: 'Department', options: data.filters.departments, many: true }, { key: 'type', label: 'Employment type', options: data.filters.types, many: true }]
  const go = (change: Record<string, string>) => { setPicked(new Set()); setDone(''); setFailed(''); set(change) }
  const toggle = (keys: string[]) => setPicked((o) => {
    const n = new Set(o)
    const all = keys.every((k) => n.has(k))
    keys.forEach((k) => (all ? n.delete(k) : n.add(k)))
    return n
  })
  const key = (id: string, date: string) => `${id}|${date}`
  const save = (body: Record<string, unknown>) => api.rotaSave({ branch: data.branch, week: data.week, ...body }).then((x) => { setDone(x.message); setFailed(''); setPicked(new Set()); setRefresh((n) => n + 1) })
  const act = (body: Record<string, unknown>) => {
    setBusy(true)
    setDone('')
    save(body).catch((e: unknown) => setFailed(e instanceof Error ? e.message : String(e))).finally(() => setBusy(false))
  }
  const cells = [...picked].map((k) => { const [employee, date] = k.split('|'); return { employee, date } })
  const text = (x: RotaCell) => (x.shift ? (
    <><Text size={200} weight="semibold">{x.name}</Text><Text size={200}>{x.times}</Text></>
  ) : <Text size={200} className={c.off}>{x.leave ?? (x.off ? 'Off' : 'Not set')}</Text>)
  return (
    <div className={page.page}>
      <PageHead title="Rota" hint="Who works which shift, week by week. Staff see a week once it is published." />
      <div className={s.bar}>
        <Dropdown aria-label="Branch" value={data.branches.find((b) => b.id === data.branch)?.label ?? ''} selectedOptions={[data.branch]} style={{ minWidth: 200 }} onOptionSelect={(_, d) => go({ branch: d.optionValue ?? '' })}>
          {data.branches.map((b) => <Option key={b.id} value={b.id}>{b.label}</Option>)}
        </Dropdown>
        <Button icon={<ChevronLeftRegular />} aria-label="The week before" onClick={() => go({ week: data.previous })} />
        <Text weight="semibold">{data.label}</Text>
        <Button icon={<ChevronRightRegular />} aria-label="The week after" onClick={() => go({ week: data.next })} />
        <Button appearance="subtle" onClick={() => go({ week: '' })}>This week</Button>
        <Filters fields={fields} params={params} set={go as (p: object) => void} />
        {loading && <Spinner size="tiny" />}
        <span className={s.grow} />
        {data.can_setup && <Button appearance="subtle" icon={<SettingsRegular />} onClick={() => navigate('/office/working-hours')}>Shifts</Button>}
        <Button icon={<CopyRegular />} disabled={busy} onClick={() => act({ action: 'copy' })}>Copy the week before</Button>
        <ExportMenu url="/office-api/rota/export" query={serialize({ ...params, branch: data.branch, week: data.week })} total={data.rows.length} />
        <Button appearance="primary" icon={<CalendarCheckmarkRegular />} disabled={busy || data.unpublished === 0} onClick={() => setPublish(true)}>Publish</Button>
      </div>
      {(error || failed) && <MessageBar intent="error" style={{ marginBottom: 12 }}><MessageBarBody>{error || failed}</MessageBarBody></MessageBar>}
      {done && <MessageBar intent="success" style={{ marginBottom: 12 }}><MessageBarBody>{done}</MessageBarBody></MessageBar>}
      {data.shifts.length === 0 && <MessageBar intent="warning" style={{ marginBottom: 12 }}><MessageBarBody>There are no shifts yet. {data.can_setup ? 'Add them under Working hours first.' : 'Ask HR to add them under Working hours.'}</MessageBarBody></MessageBar>}
      {data.unpublished > 0 && <MessageBar intent="info" style={{ marginBottom: 12 }}><MessageBarBody>{data.unpublished === 1 ? '1 day is a draft' : `${data.unpublished} days are drafts`}: staff do not see {data.unpublished === 1 ? 'it' : 'them'} until you publish.</MessageBarBody></MessageBar>}
      <FilterChips fields={fields} params={params} set={go as (p: object) => void} />
      <div className={c.wrap}>
        <table className={c.table} aria-label="Rota">
          <thead>
            <tr>
              <th className={mergeClasses(c.head, c.who, c.whoHead)} scope="col"><Text size={200} weight="semibold">Employee</Text></th>
              {data.days.map((d) => (
                <th key={d.date} className={mergeClasses(c.head, d.today && c.today)} scope="col">
                  <button type="button" className={c.plain} title="Pick everyone on this day" onClick={() => toggle(data.rows.map((r) => key(r.id, d.date)))}><Text size={200} weight="semibold">{d.label}</Text></button>
                  <Text size={100} block align="center" className={s.muted}>{d.holiday ?? `${d.working} working`}</Text>
                </th>
              ))}
              <th className={mergeClasses(c.head, c.hours)} scope="col"><Text size={200} weight="semibold">Hours</Text></th>
            </tr>
          </thead>
          <tbody>
            {data.rows.length === 0 && <tr><td colSpan={9} style={{ padding: 24, textAlign: 'center' }}><Text className={s.muted}>No employees here.</Text></td></tr>}
            {data.rows.map((r) => (
              <tr key={r.id} className={c.row}>
                <th className={c.who} scope="row">
                  <button type="button" className={c.plain} title="Pick this person's whole week" onClick={() => toggle(r.cells.map((x) => key(r.id, x.date)))}><Text weight="semibold">{r.name}</Text></button>
                  <Text size={200} block className={s.muted}>{r.job_title ?? r.department ?? ''}</Text>
                </th>
                {r.cells.map((x) => {
                  const on = picked.has(key(r.id, x.date))
                  return (
                    <td key={x.date} className={c.cell}>
                      <button type="button" aria-pressed={on} aria-label={`${r.name}, ${data.days.find((d) => d.date === x.date)?.label}: ${x.shift ? `${x.name} ${x.times}` : x.leave ?? (x.off ? 'off' : 'not set')}`}
                        className={mergeClasses(c.pick, x.source === 'rota' && c.set, !!x.shift && c.shift, on && c.picked)} style={x.shift && x.colour ? { borderInlineStartColor: COLOUR[x.colour] } : undefined}
                        onClick={() => toggle([key(r.id, x.date)])}>
                        {text(x)}
                        {x.shift && x.leave && <Text size={100} className={c.off}>{x.leave}</Text>}
                        {!x.published && <Badge size="small" appearance="tint" color="warning">Draft</Badge>}
                        {x.warning && <Tooltip content={x.warning} relationship="description"><Text size={100} style={{ color: 'var(--zx-bad)', display: 'inline-flex', gap: 3, alignItems: 'center' }}><WarningRegular />{x.warning}</Text></Tooltip>}
                      </button>
                    </td>
                  )
                })}
                <td className={c.hours}><Text size={200}>{r.hours}</Text></td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
      <Text block size={200} className={s.muted} style={{ marginBottom: 12 }}>A dashed line: from the person's weekly hours. A full line: put on the rota for this day. Pick days, then choose the shift below. A name picks the whole week, a day picks everyone.</Text>
      {picked.size > 0 && (
        <div className={c.bar} data-edge="bottom">
          <Text weight="semibold">{picked.size === 1 ? '1 day' : `${picked.size} days`}:</Text>
          {data.shifts.map((x) => <Button key={x.id} size="small" disabled={busy} style={{ borderInlineStartColor: COLOUR[x.colour], borderInlineStartWidth: 4 }} onClick={() => act({ action: 'set', shift: x.id, cells })}>{x.label}</Button>)}
          <Button size="small" disabled={busy} onClick={() => act({ action: 'set', shift: null, cells })}>Day off</Button>
          <Button size="small" appearance="subtle" disabled={busy} onClick={() => act({ action: 'clear', cells })}>Back to weekly hours</Button>
          <span className={s.grow} />
          <Button size="small" appearance="subtle" onClick={() => setPicked(new Set())}>Clear the choice</Button>
        </div>
      )}
      {publish && (
        <Ask title="Publish this week?" go="Publish" ready onClose={() => setPublish(false)} run={() => save({ action: 'publish' }).then(() => setPublish(false))}>
          <Text>{data.label}. Staff see their shifts under My leave & payslips, and coming late or not at all counts from now on. Later changes to this week show at once.</Text>
        </Ask>
      )}
    </div>
  )
}
