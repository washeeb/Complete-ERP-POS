import { Button, Menu, MenuItem, MenuList, MenuPopover, MenuTrigger, MessageBar, MessageBarBody, Text } from '@fluentui/react-components'
import { AddRegular, MoreHorizontalRegular } from '@fluentui/react-icons'
import { useState } from 'react'
import { api, type PayItemList, type PayItemSave } from '../api'
import { Ask } from '../form/Ask'
import { Choose, TextField, Toggle } from '../form/Fields'
import { BackLink } from '../list/BackLink'
import { DataTable } from '../list/DataTable'
import { PageHead, usePageStyles } from '../list/ListParts'
import { serialize, str, useQueryParams } from '../list/query'
import { useList } from '../list/useList'
import { navigate } from '../nav'
import { ShowFilter, Status } from './CompanyParts'
import { ToneBadge, useProcStyles } from './ProcurementParts'

type Row = PayItemList['rows'][number]
const NEW: PayItemSave = { name: '', kind: 'allowance', basis: 'amount', value: '', taxable: true, follows_leave: false, account_id: '' }

/**
 * Payroll → Allowances and deductions (owner 2026-12-24): what the company pays beside basic salary (housing, fuel,
 * phone…) and what it takes from pay for others (union dues, credit union…). HR gives them to people on the employee form.
 */
export function PayItemsPage() {
  const page = usePageStyles()
  const s = useProcStyles()
  const [params, set] = useQueryParams()
  const [refresh, setRefresh] = useState(0)
  const { data, loading, error } = useList(api.payItems, serialize(params), refresh)
  const [edit, setEdit] = useState<{ row: Row | null; v: PayItemSave } | null>(null)
  const [ask, setAsk] = useState<{ row: Row; restore: boolean } | null>(null)
  const [why, setWhy] = useState('')
  const [done, setDone] = useState('')
  const finish = (x: { message: string }) => { setEdit(null); setAsk(null); setDone(x.message); setRefresh((n) => n + 1) }
  const put = (d: Partial<PayItemSave>) => setEdit((e) => (e ? { ...e, v: { ...e.v, ...d } } : e))
  const fixed = (edit?.row?.people ?? 0) > 0 // people have it: what it is stays
  const v = edit?.v
  return (
    <div className={page.page}>
      <BackLink onClick={() => navigate('/office/payroll')}>Payroll</BackLink>
      <PageHead title="Allowances and deductions" hint="What is paid beside basic salary, and what is taken from pay for others. Add your own, then give them to people on the employee's page." />
      <div className={s.bar}>
        <ShowFilter value={str(params, 'show')} onChange={(x) => set({ show: x })} />
        <span className={s.grow} />
        {data?.can_manage && <Button appearance="primary" icon={<AddRegular />} onClick={() => { setDone(''); setEdit({ row: null, v: NEW }) }}>New allowance or deduction</Button>}
      </div>
      {error && <MessageBar intent="error" style={{ marginBottom: 12 }}><MessageBarBody>{error}</MessageBarBody></MessageBar>}
      {done && <MessageBar intent="success" style={{ marginBottom: 12 }}><MessageBarBody>{done}</MessageBarBody></MessageBar>}
      <DataTable<Row> label="Allowances and deductions" rows={data?.rows ?? []} sort="name" dir="asc" loading={loading} empty="None yet." onSort={() => undefined}
        onOpen={(r) => { if (r.can_edit) { setDone(''); setEdit({ row: r, v: { name: r.name, kind: r.kind, basis: r.basis, value: r.value, taxable: r.taxable, follows_leave: r.follows_leave, account_id: r.account_id } }) } }}
        columns={[
          { key: 'name', label: 'Name', render: (r) => <Text weight="semibold">{r.name}</Text> },
          { key: 'kind', label: 'What it is', render: (r) => <ToneBadge tone={r.kind === 'deduction' ? 'warning' : 'success'} label={r.kind === 'deduction' ? 'Deduction' : 'Allowance'} /> },
          { key: 'value', label: 'Usual amount', end: true, render: (r) => (r.value ? (r.basis === 'percent' ? `${r.value}% of basic` : r.value) : r.basis === 'percent' ? '% of basic, set per person' : 'Set per person') },
          { key: 'how', label: 'Tax and books', render: (r) => (r.kind === 'deduction' ? r.account ?? 'Other deductions from pay payable' : [r.taxable ? 'Taxed' : 'Not taxed', r.follows_leave ? 'less with unpaid leave' : ''].filter(Boolean).join(', ')) },
          { key: 'people', label: 'Employees', end: true, render: (r) => r.people },
          { key: 'status', label: 'Status', render: (r) => <Status r={r} /> },
          { key: 'act', label: '', render: (r) => (r.can_archive || r.can_restore) && (
            <Menu><MenuTrigger disableButtonEnhancement><Button size="small" appearance="subtle" icon={<MoreHorizontalRegular />} aria-label={`Act on ${r.name}`} onClick={(e) => e.stopPropagation()} /></MenuTrigger>
              <MenuPopover><MenuList>
                {r.can_archive && <MenuItem onClick={() => { setWhy(''); setDone(''); setAsk({ row: r, restore: false }) }}>Archive</MenuItem>}
                {r.can_restore && <MenuItem onClick={() => { setDone(''); setAsk({ row: r, restore: true }) }}>Restore</MenuItem>}
              </MenuList></MenuPopover></Menu>
          ) },
        ]} />

      {edit && v && (
        <Ask title={edit.row ? 'Change' : 'New allowance or deduction'} go="Save" ready={v.name.trim() !== ''} onClose={() => setEdit(null)} run={() => api.savePayItem(edit.row?.id ?? null, v).then(finish)}>
          <div className={s.one}>
            <TextField label="Name" required maxLength={60} value={v.name} onChange={(x) => put({ name: x })} placeholder="e.g. Housing allowance, Union dues" />
            <Choose label="What it is" required disabled={fixed} options={data?.kinds ?? []} value={v.kind} onChange={(x) => put({ kind: x })} />
            <Choose label="Worked out as" required disabled={fixed} options={data?.bases ?? []} value={v.basis} onChange={(x) => put({ basis: x, value: '' })}
              hint={fixed ? 'People already have it, so these two stay. Add another one if you need it different.' : undefined} />
            <TextField label={v.basis === 'percent' ? 'Usual % of basic salary' : 'Usual amount a month'} type="number" min={0} max={v.basis === 'percent' ? 100 : undefined} step="any" value={v.value} onChange={(x) => put({ value: x })}
              hint="Filled in when you give it to someone; you can change it for each person. Changing it here does not change people who already have it." />
            {v.kind === 'allowance' ? <>
              <Toggle label="Taxed (PAYE)" value={v.taxable} onChange={(x) => put({ taxable: x })} hint="Most cash allowances are taxed. Ask your accountant before turning this off." />
              <Toggle label="Less when someone takes unpaid leave" value={v.follows_leave} onChange={(x) => put({ follows_leave: x })} hint="Off: paid in full whatever leave they take." />
            </> : (
              <Choose label="Owed on this account until you pay it over" options={data?.accounts ?? []} value={v.account_id} onChange={(x) => put({ account_id: x })} clearable
                hint="Empty: Other deductions from pay payable. Your own account for each one shows at a glance what to pay the union or credit union." />
            )}
          </div>
        </Ask>
      )}
      {ask && !ask.restore && (
        <Ask title={`Archive ${ask.row.name}?`} go="Archive" ready={why.trim().length >= 3 && ask.row.archive_blockers.length === 0} onClose={() => setAsk(null)}
          run={() => api.payItemArchive(ask.row.id, false, why).then(finish)}>
          <div className={s.one}>
            {ask.row.archive_blockers.length > 0 && <Text>It cannot be archived yet. {ask.row.archive_blockers.join(' ')}</Text>}
            <Text>It leaves the lists people choose from. Payslips already made keep it.</Text>
            <TextField label="Why" required maxLength={255} value={why} onChange={setWhy} />
          </div>
        </Ask>
      )}
      {ask?.restore && (
        <Ask title={`Restore ${ask.row.name}?`} go="Restore" ready onClose={() => setAsk(null)} run={() => api.payItemArchive(ask.row.id, true, '').then(finish)}>
          <Text>It comes back into the lists.</Text>
        </Ask>
      )}
    </div>
  )
}
