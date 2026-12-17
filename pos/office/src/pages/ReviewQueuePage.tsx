import {
  Badge, Button, Dialog, DialogActions, DialogBody, DialogContent, DialogSurface, DialogTitle, Dropdown, Field, Link, makeStyles, MessageBar, MessageBarBody,
  Option, Table, TableBody, TableCell, TableHeader, TableHeaderCell, TableRow, Text, Textarea, tokens,
} from '@fluentui/react-components'
import { CheckmarkRegular, ClipboardTaskListLtrRegular, OpenRegular, ReceiptRegular } from '@fluentui/react-icons'
import { useState } from 'react'
import { api, type ReviewRow } from '../api'
import { keepMoneyTogether } from '../home/format'
import { Ask } from '../form/Ask'
import { DataTable, Pager, type Column } from '../list/DataTable'
import { PageHead, usePageStyles, when } from '../list/ListParts'
import { serialize, str, useQueryParams } from '../list/query'
import { useList } from '../list/useList'
import { navigate } from '../nav'

const useStyles = makeStyles({
  bar: { display: 'flex', alignItems: 'flex-end', gap: '8px 12px', flexWrap: 'wrap', marginBottom: '10px' },
  muted: { color: tokens.colorNeutralForeground3 },
  acts: { display: 'flex', gap: '6px', justifyContent: 'flex-end' },
  nowrap: { whiteSpace: 'nowrap' },
  body: { display: 'flex', flexDirection: 'column', gap: '12px', '& > *': { flexShrink: 0 } },
  facts: { display: 'grid', gridTemplateColumns: 'max-content 1fr', gap: '4px 16px', margin: 0 },
  links: { display: 'flex', flexWrap: 'wrap', gap: '4px 16px' },
  wide: { overflowX: 'auto' },
})

const SHOW = [['open', 'Open'], ['resolved', 'Resolved'], ['all', 'All']]

/**
 * The review queue (part 16): offline and sync situations the system must not decide alone. Each entry names what to
 * deal with (the product, the quantity in its unit, the price charged and the price now); opening it shows the lines,
 * each time it happened, links to the sale, the product and its stock ledger, and the action that settles it (count the
 * product). Resolve says what was checked or done.
 */
export function ReviewQueuePage() {
  const page = usePageStyles()
  const s = useStyles()
  const [params, set] = useQueryParams()
  const [nonce, setNonce] = useState(0)
  const { data, loading, error } = useList(api.reviewQueue, serialize(params), nonce)
  const [open, setOpen] = useState<ReviewRow | null>(null)
  const [resolving, setResolving] = useState<ReviewRow | null>(null)
  const [text, setText] = useState('')
  const [done, setDone] = useState('')
  const type = str(params, 'type')
  const resolve = (r: ReviewRow) => { setDone(''); setText(''); setOpen(null); setResolving(r) }
  const columns: Column<ReviewRow>[] = [
    { key: 'at', label: 'When', render: (r) => <span className={s.nowrap}>{when(r.at)}{r.last_at && <Text block size={200} className={s.muted}>last {when(r.last_at)}</Text>}</span> },
    { key: 'type', label: 'Type', render: (r) => <Badge appearance="tint" color={r.mild ? 'warning' : 'danger'}>{r.type_label}</Badge> },
    { key: 'branch', label: 'Branch', render: (r) => r.branch ?? '—' },
    { key: 'summary', label: 'Summary', width: '40%', render: (r) => <>{keepMoneyTogether(r.summary)}{r.times > 1 && <Badge appearance="outline" size="small" style={{ marginLeft: 6 }}>{r.times} times</Badge>}</> },
    { key: 'status', label: 'Status', render: (r) => <Badge appearance="tint" color={r.status === 'open' ? 'warning' : 'success'}>{r.status === 'open' ? 'Open' : 'Resolved'}</Badge> },
    { key: 'resolution', label: 'Resolution', render: (r) => (r.resolution ? <>{r.resolution}<Text block size={200} className={s.muted}>{r.resolved}</Text></> : '—') },
    { key: 'acts', label: '', render: (r) => (
      <div className={s.acts}>
        <Button size="small" icon={<OpenRegular />} onClick={(e) => { e.stopPropagation(); setOpen(r) }}>Details</Button>
        {r.status === 'open' && <Button size="small" appearance="primary" icon={<CheckmarkRegular />} onClick={(e) => { e.stopPropagation(); resolve(r) }}>Resolve</Button>}
      </div>
    ) },
  ]
  return (
    <div className={page.page}>
      <PageHead title="Review queue" hint="Offline and sync situations a person must decide. Open one to see exactly what it is about, then say what you checked or did." />
      <div className={s.bar}>
        <Field label="Show" size="small">
          <Dropdown size="small" style={{ minWidth: 130 }} value={SHOW.find((x) => x[0] === (data?.status ?? 'open'))?.[1] ?? ''} selectedOptions={[data?.status ?? 'open']}
            onOptionSelect={(_, d) => set({ status: d.optionValue ?? '' })}>
            {SHOW.map(([k, l]) => <Option key={k} value={k}>{l}</Option>)}
          </Dropdown>
        </Field>
        <Field label="Type" size="small">
          <Dropdown size="small" style={{ minWidth: 220 }} value={type ? data?.types.find((x) => x.id === type)?.label ?? '' : 'Any type'} selectedOptions={[type]}
            onOptionSelect={(_, d) => set({ type: d.optionValue ?? '' })}>
            <Option value="">Any type</Option>{(data?.types ?? []).map((o) => <Option key={o.id} value={o.id}>{o.label}</Option>)}
          </Dropdown>
        </Field>
      </div>
      {error && <MessageBar intent="error" style={{ marginBottom: 12 }}><MessageBarBody>{error}</MessageBarBody></MessageBar>}
      {done && <MessageBar intent="success" style={{ marginBottom: 12 }}><MessageBarBody>{done}</MessageBarBody></MessageBar>}
      <DataTable label="Review queue" columns={columns} rows={data?.rows ?? []} sort="at" dir="desc" loading={loading}
        empty="Nothing to review here." onSort={() => undefined} onOpen={(r) => setOpen(r)} />
      {data && <Pager page={data.page} per={data.per} total={data.total} options={[10, 25, 50, 100]} onPage={(p) => set({ page: String(p) })} onPer={(n) => set({ per: String(n) })} />}
      {open && <Details row={open} onClose={() => setOpen(null)} onResolve={() => resolve(open)} />}
      {resolving && (
        <Ask title="Resolve" go="Resolve" ready={text.trim() !== ''} onClose={() => setResolving(null)}
          run={async () => { const r = await api.resolveReview(resolving.id, text); setResolving(null); setDone(r.message); setNonce((n) => n + 1) }}>
          <Text block style={{ marginBottom: 8 }}>{resolving.summary}</Text>
          <Field label="What did you check or do?" required>
            <Textarea maxLength={255} value={text} placeholder="e.g. Price change was announced late; accepted. / Counted 3 left; adjustment posted." onChange={(_, d) => setText(d.value)} />
          </Field>
        </Ask>
      )}
    </div>
  )
}

/** One entry opened: what it is about, line by line, each time it happened, where to look, and what settles it. */
function Details({ row, onClose, onResolve }: { row: ReviewRow; onClose: () => void; onResolve: () => void }) {
  const s = useStyles()
  const [failed, setFailed] = useState('')
  const [busy, setBusy] = useState(false)
  const count = async () => {
    if (!row.count) return
    setBusy(true); setFailed('')
    try {
      const r = await api.startCount({ warehouse_id: row.count.warehouse_id, bin_id: null, blind: true, note: `Review queue: ${row.summary}`.slice(0, 255), product_ids: [row.count.product_id] })
      navigate(`/office/counts/${r.id}`)
    } catch (e) { setFailed(e instanceof Error ? e.message : String(e)) } finally { setBusy(false) }
  }
  return (
    <Dialog open onOpenChange={(_, d) => !d.open && onClose()}>
      <DialogSurface style={{ maxWidth: 760 }}>
        <DialogBody>
          <DialogTitle>{row.type_label}</DialogTitle>
          <DialogContent className={s.body}>
            {failed && <MessageBar intent="error"><MessageBarBody>{failed}</MessageBarBody></MessageBar>}
            <Text weight="semibold">{keepMoneyTogether(row.summary)}</Text>
            <Text size={200} className={s.muted}>
              {[row.branch, `first ${when(row.at)}`, row.last_at ? `last ${when(row.last_at)} (${row.times} times)` : null].filter(Boolean).join(' · ')}
            </Text>
            {row.facts.length > 0 && (
              <dl className={s.facts}>{row.facts.map((f) => (
                <div key={f.label} style={{ display: 'contents' }}><dt className={s.muted}>{f.label}</dt><dd style={{ margin: 0 }}>{f.value}</dd></div>))}</dl>
            )}
            {row.table && (
              <div className={s.wide}>
                <Table size="small" aria-label="What it is about">
                  <TableHeader><TableRow>{row.table.columns.map((c) => <TableHeaderCell key={c}>{c}</TableHeaderCell>)}</TableRow></TableHeader>
                  <TableBody>{row.table.rows.map((r, i) => <TableRow key={i}>{r.map((c, j) => <TableCell key={j}>{c}</TableCell>)}</TableRow>)}</TableBody>
                </Table>
              </div>
            )}
            {row.occasions.length > 1 && (
              <div>
                <Text weight="semibold" block>Each time</Text>
                {row.occasions.map((o, i) => <Text block size={200} key={i}>{o}</Text>)}
              </div>
            )}
            {(row.sale || row.links.length > 0) && (
              <div className={s.links}>
                {row.sale && <Link onClick={() => navigate(row.sale!)}>The sale</Link>}
                {row.links.map((l) => <Link key={l.to} onClick={() => navigate(l.to)}>{l.label}</Link>)}
              </div>
            )}
            {row.resolution && <Text>Resolved: {row.resolution} <Text size={200} className={s.muted}>({row.resolved})</Text></Text>}
          </DialogContent>
          {/* What to do about it on the left; closing and settling it on the right (Fluent's own placement). */}
          <DialogActions position="start">
            {row.sale && <Button icon={<ReceiptRegular />} onClick={() => navigate(row.sale!)}>Open the sale</Button>}
            {row.status === 'open' && row.count && (
              <Button icon={<ClipboardTaskListLtrRegular />} disabled={busy} title={row.count.label} aria-label={row.count.label} onClick={() => void count()}>Count the stock</Button>
            )}
          </DialogActions>
          <DialogActions position="end">
            <Button onClick={onClose}>Close</Button>
            {row.status === 'open' && <Button appearance="primary" icon={<CheckmarkRegular />} onClick={onResolve}>Resolve</Button>}
          </DialogActions>
        </DialogBody>
      </DialogSurface>
    </Dialog>
  )
}
