import { Button, MessageBar, MessageBarBody, Text } from '@fluentui/react-components'
import { AddRegular, DeleteRegular } from '@fluentui/react-icons'
import { useCallback, useEffect, useState } from 'react'
import { api, type BonusData, type BonusGive, type BonusRow } from '../api'
import { Ask } from '../form/Ask'
import { Choose, ChooseMany, TextField, Toggle } from '../form/Fields'
import { money } from '../home/format'
import { BackLink } from '../list/BackLink'
import { DataTable } from '../list/DataTable'
import { PageHead, usePageStyles } from '../list/ListParts'
import { str, useQueryParams } from '../list/query'
import { navigate } from '../nav'
import { useProcStyles } from './ProcurementParts'

const WHO = [{ id: 'everyone', label: 'Everyone working here' }, { id: 'some', label: 'Some branches, departments or types' }, { id: 'people', label: 'People I choose' }]

/**
 * Payroll → Bonuses (owner 2026-12-24): bonuses and 13th month pay of one month, paid with that month's payroll. Give one
 * to many people at once, change or remove single ones until the payroll is approved.
 */
export function BonusesPage() {
  const page = usePageStyles()
  const s = useProcStyles()
  const [params, set] = useQueryParams()
  const month = str(params, 'month')
  const [d, setD] = useState<BonusData | null>(null)
  const [error, setError] = useState('')
  const [done, setDone] = useState('')
  const [give, setGive] = useState<BonusGive | null>(null)
  const [edit, setEdit] = useState<{ row: BonusRow; amount: string } | null>(null)
  const [ticked, setTicked] = useState<Set<string>>(new Set())
  const [removing, setRemoving] = useState(false)
  const load = useCallback(() => {
    api.bonuses(month).then((x) => { setD(x); setError('') }).catch((e: unknown) => setError(e instanceof Error ? e.message : String(e)))
  }, [month])
  useEffect(load, [load])
  const finish = (x: { message: string }) => { setGive(null); setEdit(null); setRemoving(false); setTicked(new Set()); setDone(x.message); load() }
  const m = (x: number) => (d ? money(x, d.currency, d.exponent) : '')
  const put = (x: Partial<BonusGive>) => setGive((o) => (o ? { ...o, ...x } : o))
  const chosen = !!give && (give.who === 'everyone' || (give.who === 'people' ? give.people.length > 0 : give.branch.length + give.department.length + give.type.length > 0))
  const open = (o: Partial<BonusGive>) => { setDone(''); setGive({ name: '', month: d?.month ?? '', basis: 'amount', value: '', share: false, who: 'everyone', branch: [], department: [], type: [], people: [], ...o }) }
  return (
    <div className={page.page}>
      <BackLink onClick={() => navigate('/office/payroll')}>Payroll</BackLink>
      <PageHead title="Bonuses and 13th month" hint="Paid once, with the payroll of the month you choose. A year's bonuses are taxed at the bonus rate up to a share of annual basic salary; the rest is taxed like salary." />
      <div className={s.bar} style={{ alignItems: 'flex-end' }}>
        <div style={{ width: 200 }}><TextField label="Payroll of" type="month" value={month || d?.month || ''} onChange={(x) => { setDone(''); setTicked(new Set()); set({ month: x }) }} /></div>
        {d?.run && <Button appearance="subtle" onClick={() => navigate(`/office/payroll/${d.run!.id}`)}>{`${d.run.number} (${d.run.status})`}</Button>}
        <span className={s.grow} />
        {d?.can_manage && ticked.size > 0 && <Button icon={<DeleteRegular />} onClick={() => { setDone(''); setRemoving(true) }}>{`Remove ${ticked.size}`}</Button>}
        {d?.can_manage && <Button onClick={() => open({ name: '13th month', basis: 'percent', value: '100', share: true })}>13th month</Button>}
        {d?.can_manage && <Button appearance="primary" icon={<AddRegular />} onClick={() => open({})}>Give a bonus</Button>}
      </div>
      {error && <MessageBar intent="error" style={{ marginBottom: 12 }}><MessageBarBody>{error}</MessageBarBody></MessageBar>}
      {done && <MessageBar intent="success" style={{ marginBottom: 12 }}><MessageBarBody>{done}{d?.run && d.open ? ' Recalculate this month\'s payroll to include the change.' : ''}</MessageBarBody></MessageBar>}
      {d && !d.open && <MessageBar style={{ marginBottom: 12 }}><MessageBarBody>{`The payroll of ${d.label} is already ${d.run?.status.toLowerCase()}, so its bonuses stay as they are.`}</MessageBarBody></MessageBar>}
      <DataTable<BonusRow> label="Bonuses" rows={d?.rows ?? []} sort="name" dir="asc" loading={!d && !error} empty={`No bonuses for ${d?.label ?? 'this month'}.`} onSort={() => undefined}
        onOpen={(r) => { if (d?.can_manage) { setDone(''); setEdit({ row: r, amount: (r.amount / 10 ** d.exponent).toFixed(d.exponent) }) } }}
        selected={d?.can_manage ? ticked : undefined} onSelect={(some, on) => setTicked((o) => { const n = new Set(o); some.forEach((x) => (on ? n.add(x) : n.delete(x))); return n })}
        columns={[
          { key: 'employee', label: 'Employee', render: (r) => <><Text weight="semibold">{r.employee}</Text><Text size={200} block className={s.muted}>{[r.number, r.branch, r.department].filter(Boolean).join(' · ')}</Text></> },
          { key: 'name', label: 'What for', render: (r) => r.name },
          { key: 'amount', label: 'Amount', end: true, render: (r) => <Text weight="semibold">{m(r.amount)}</Text> },
          { key: 'how', label: 'Worked out', render: (r) => r.how ?? '—' },
          { key: 'by', label: 'Entered by', render: (r) => r.by ?? '—' },
        ]} />
      {d && d.rows.length > 0 && <Text block style={{ marginTop: 10 }}>{`${d.rows.length} ${d.rows.length === 1 ? 'bonus' : 'bonuses'}, ${m(d.total)} before tax`}</Text>}

      {give && d && (
        <Ask title={give.name === '13th month' ? '13th month pay' : 'Give a bonus'} go="Give" ready={give.name.trim() !== '' && !!give.month && Number(give.value) > 0 && chosen} onClose={() => setGive(null)}
          run={() => api.giveBonus(give).then((x) => { set({ month: give.month }); finish(x) })}>
          <div className={s.one}>
            <TextField label="Name on the payslip" required maxLength={60} value={give.name} onChange={(x) => put({ name: x })} placeholder="e.g. Christmas bonus" />
            <TextField label="Paid with the payroll of" required type="month" value={give.month} onChange={(x) => put({ month: x })} />
            <Choose label="Worked out as" required options={d.bases} value={give.basis} onChange={(x) => put({ basis: x, value: '' })} />
            <TextField label={give.basis === 'percent' ? '% of a month\'s basic salary' : 'Amount for each person'} required type="number" min={0} step="any" prefix={give.basis === 'percent' ? '%' : d.currency} value={give.value} onChange={(x) => put({ value: x })}
              hint={give.basis === 'percent' ? '100 is one full month\'s basic salary.' : undefined} />
            <Toggle label="Less for people who joined this year" value={give.share} onChange={(x) => put({ share: x })} hint="They get the share of the months they have worked this year, up to the month it is paid." />
            <Choose label="Who gets it" required options={WHO} value={give.who} onChange={(x) => put({ who: x })} />
            {give.who === 'some' && <>
              <ChooseMany label="Branches" options={d.filters.branches} value={give.branch} onChange={(x) => put({ branch: x })} placeholder="Any" />
              <ChooseMany label="Departments" options={d.filters.departments} value={give.department} onChange={(x) => put({ department: x })} placeholder="Any" />
              <ChooseMany label="Employment types" options={d.filters.types} value={give.type} onChange={(x) => put({ type: x })} placeholder="Any" />
            </>}
            {give.who === 'people' && <ChooseMany label="People" options={d.people} value={give.people} onChange={(x) => put({ people: x })} placeholder="Choose" />}
            <Text size={200} className={s.muted}>Someone who already has one with this name in that month is left as they are. Whoever enters a bonus cannot approve that payroll.</Text>
          </div>
        </Ask>
      )}
      {edit && d && (
        <Ask title={`${edit.row.name}: ${edit.row.employee}`} go="Save" ready={Number(edit.amount) > 0} onClose={() => setEdit(null)} run={() => api.changeBonus(edit.row.id, edit.amount).then(finish)}>
          <TextField label="Amount" required type="number" min={0} step="any" prefix={d.currency} value={edit.amount} onChange={(x) => setEdit({ ...edit, amount: x })} />
        </Ask>
      )}
      {removing && (
        <Ask title={`Remove ${ticked.size} ${ticked.size === 1 ? 'bonus' : 'bonuses'}?`} go="Remove" ready onClose={() => setRemoving(false)} run={() => api.removeBonuses([...ticked]).then(finish)}>
          <Text>They will not be paid. The activity log keeps who removed them.</Text>
        </Ask>
      )}
    </div>
  )
}
