import { Button, makeStyles, MessageBar, MessageBarBody, SearchBox, Spinner, Switch, Text, tokens, Tooltip } from '@fluentui/react-components'
import { ArrowSyncRegular, CheckmarkRegular, CopyRegular, PeopleRegular, ShieldCheckmarkRegular, SparkleRegular } from '@fluentui/react-icons'
import { useEffect, useState } from 'react'
import { api, type EntryCheckList } from '../api'
import { keepMoneyTogether } from '../home/format'
import { Ask } from '../form/Ask'
import { TextField } from '../form/Fields'
import { DataTable, Pager } from '../list/DataTable'
import { PageHead, usePageStyles } from '../list/ListParts'
import { serialize, str, useQueryParams } from '../list/query'
import { useList } from '../list/useList'
import { Pick } from './CrmLeadsPage'
import { ToneBadge, useProcStyles } from './ProcurementParts'
import { count } from '../../../src/words'

type Row = EntryCheckList['rows'][number]

const useStyles = makeStyles({
  cards: { display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(130px, 1fr))', gap: '10px', marginBottom: '12px' },
  card: { display: 'grid', gap: '2px', textAlign: 'left', padding: '12px 14px', borderRadius: tokens.borderRadiusLarge, cursor: 'pointer', font: 'inherit', color: 'inherit',
    backgroundColor: tokens.colorNeutralBackground1, border: `1px solid ${tokens.colorNeutralStroke2}`, ':hover': { backgroundColor: tokens.colorNeutralBackground1Hover },
    ':focus-visible': { outline: `2px solid ${tokens.colorStrokeFocus2}` } },
  on: { border: `1px solid ${tokens.colorBrandStroke1}`, boxShadow: `inset 0 0 0 1px ${tokens.colorBrandStroke1}` },
  count: { fontSize: tokens.fontSizeHero700, fontWeight: tokens.fontWeightSemibold, lineHeight: tokens.lineHeightHero700 },
  high: { color: tokens.colorPaletteRedForeground1 },
  ai: { display: 'grid', gap: '8px', padding: '12px 14px', marginBottom: '12px', borderRadius: tokens.borderRadiusLarge,
    backgroundColor: tokens.colorNeutralBackground1, border: `1px solid ${tokens.colorNeutralStroke2}` },
  aiHead: { display: 'flex', alignItems: 'center', gap: '8px', flexWrap: 'wrap' },
  aiText: { whiteSpace: 'pre-wrap', lineHeight: tokens.lineHeightBase400 },
  people: { display: 'grid', gridTemplateColumns: 'repeat(auto-fill, minmax(240px, 1fr))', gap: '2px 16px' },
})

/**
 * Insights → Check entries (owner 2026-12-04): what the nightly entry checks found in till shifts, refunds, discounts,
 * stock and the timing of entries. Each finding is a reason to look, not proof: someone marks it checked (a real
 * problem, with what was done) or fine. ZionEX Business Intelligence can say what to look at first; the owner chooses
 * who else sees the page.
 */
export function EntryChecksPage() {
  const page = usePageStyles()
  const s = useProcStyles()
  const c = useStyles()
  const [params, set] = useQueryParams()
  const [refresh, setRefresh] = useState(0)
  const { data, loading, error } = useList(api.entryChecks, serialize(params), refresh)
  const [q, setQ] = useState(str(params, 'q'))
  const [review, setReview] = useState<{ row: Row; status: 'checked' | 'fine' } | null>(null)
  const [note, setNote] = useState('')
  const [done, setDone] = useState('')
  const [fail, setFail] = useState('')
  const [running, setRunning] = useState(false)
  const [advice, setAdvice] = useState<{ busy: boolean; text: string; notice: string | null } | null>(null)
  const [people, setPeople] = useState<{ id: string; name: string; on: boolean }[] | null>(null)
  useEffect(() => {
    const t = setTimeout(() => { if (q !== str(params, 'q')) set({ q }) }, 300)
    return () => clearTimeout(t)
  }, [q]) // eslint-disable-line react-hooks/exhaustive-deps
  const status = data?.status ?? (str(params, 'status') || 'open')
  const area = str(params, 'area')
  const say = (m: string) => { setDone(m); setFail('') }
  const oops = (e: unknown) => { setFail(e instanceof Error ? e.message : String(e)); setDone('') }
  const rerun = () => {
    setRunning(true)
    api.runEntryChecks().then((x) => { say(x.message); setRefresh((n) => n + 1) }).catch(oops).finally(() => setRunning(false))
  }
  const explain = () => {
    setAdvice({ busy: true, text: '', notice: null })
    api.explainEntryChecks().then((x) => setAdvice({ busy: false, ...x })).catch((e: unknown) => setAdvice({ busy: false, text: '', notice: e instanceof Error ? e.message : String(e) }))
  }
  const togglePeople = () => {
    if (people) return setPeople(null)
    api.entryCheckPeople().then((x) => setPeople(x.people)).catch(oops)
  }
  const setPerson = (id: string, on: boolean) => api.setEntryCheckPerson(id, on)
    .then((x) => { say(x.message); setPeople((p) => p?.map((u) => (u.id === id ? { ...u, on } : u)) ?? null) }).catch(oops)
  const name = data?.name ?? 'ZionEX Business Intelligence'
  const openCount = data?.summary.reduce((n, a) => n + a.open, 0) ?? 0
  return (
    <div className={page.page}>
      <PageHead title="Check entries" hint="Till shortfalls, refunds, discounts, stock losses and odd entries found by the nightly checks. Each one is a reason to look, not proof." />
      {data && (
        <div className={c.cards} role="group" aria-label="To check by area">
          {data.summary.map((a) => (
            <button key={a.id} type="button" className={`${c.card} ${area === a.id ? c.on : ''}`} aria-pressed={area === a.id}
              onClick={() => set({ area: area === a.id ? '' : a.id, status: 'open', page: '' })}>
              <Text size={200} className={s.muted}>{a.label}</Text>
              <span className={c.count}>{a.open}</span>
              <Text size={200} className={a.high ? c.high : s.muted}>{a.high ? `${a.high} high` : a.open ? 'to check' : 'nothing to check'}</Text>
            </button>
          ))}
        </div>
      )}
      {data && openCount > 0 && (
        <div className={c.ai}>
          <div className={c.aiHead}>
            <SparkleRegular aria-hidden />
            <Text weight="semibold" style={{ flex: '1 1 260px' }}>What should I look at first?</Text>
            <Tooltip content={data.ai ?? `${name} reads the ${count(openCount, 'open finding')} and ranks them. Staff names are hidden from a cloud AI.`} relationship="description">
              <Button appearance="primary" icon={<SparkleRegular />} disabled={!!data.ai || advice?.busy} onClick={explain}>{advice?.busy ? 'Reading…' : `Ask ${name}`}</Button>
            </Tooltip>
            {advice?.text && <Button icon={<CopyRegular />} onClick={() => navigator.clipboard?.writeText(advice.text).then(() => say('Copied.'))}>Copy</Button>}
          </div>
          {advice?.busy && <Spinner size="tiny" label={`${name} is reading the findings…`} labelPosition="after" />}
          {advice?.notice && <Text className={s.muted}>{advice.notice}</Text>}
          {advice?.text && <Text className={c.aiText}>{advice.text}</Text>}
        </div>
      )}
      <div className={s.bar}>
        <SearchBox className={s.search} placeholder="Search findings or names" value={q} onChange={(_, d) => setQ(d.value)} aria-label="Search findings" />
        <Pick label="Status" any="Any status" options={data?.statuses ?? []} value={status === 'all' ? '' : status} onChange={(v) => set({ status: v || 'all', page: '' })} />
        <Pick label="Area" any="Any area" options={data?.areas ?? []} value={area} onChange={(v) => set({ area: v, page: '' })} />
        <Pick label="Check" any="Any check" options={data?.checks ?? []} value={str(params, 'check')} onChange={(v) => set({ check: v, page: '' })} width={200} />
        <Pick label="Severity" any="Any severity" options={data?.severities ?? []} value={str(params, 'severity')} onChange={(v) => set({ severity: v, page: '' })} />
        <span className={s.grow} />
        {data?.can_choose_people && <Button icon={<PeopleRegular />} aria-expanded={!!people} onClick={togglePeople}>Who sees this</Button>}
        {data?.can_run && <Button icon={<ArrowSyncRegular />} disabled={running} onClick={rerun}>{running ? 'Checking…' : 'Check now'}</Button>}
      </div>
      {people && (
        <div className={c.ai} role="region" aria-label="Who sees Check entries">
          <Text weight="semibold">Who sees Check entries</Text>
          <Text size={200} className={s.muted}>People whose role allows it. Switch someone off to keep them out (they no longer see the page, the bell summary or these answers in Ask your business). You and SyncLytics support always see it.</Text>
          {people.length === 0 ? <Text className={s.muted}>Nobody else holds it. Give it through a role (People → Roles: “See Check entries”).</Text> : (
            <div className={c.people}>
              {people.map((u) => <Switch key={u.id} label={u.name} checked={u.on} onChange={(_, d) => setPerson(u.id, d.checked)} />)}
            </div>
          )}
        </div>
      )}
      {(error || fail) && <MessageBar intent="error" style={{ marginBottom: 12 }}><MessageBarBody>{error || fail}</MessageBarBody></MessageBar>}
      {done && <MessageBar intent="success" style={{ marginBottom: 12 }}><MessageBarBody>{done}</MessageBarBody></MessageBar>}
      <DataTable<Row> label="Findings" rows={data?.rows ?? []} sort="when" dir="desc" loading={loading} empty={status === 'open' ? 'Nothing to check. The checks run every morning.' : 'No findings match.'}
        onSort={() => undefined} onOpen={() => undefined}
        columns={[
          { key: 'severity', label: 'Severity', render: (r) => <ToneBadge tone={r.tone} label={r.severity} /> },
          { key: 'when', label: 'When', render: (r) => r.when },
          { key: 'check', label: 'Check', render: (r) => <><Text>{r.check}</Text><Text size={200} block className={s.muted}>{r.area}</Text></> },
          { key: 'title', label: 'Finding', render: (r) => <>
            <Text weight="semibold">{keepMoneyTogether(r.title)}</Text>
            {r.detail && <Text size={200} block className={s.muted}>{keepMoneyTogether(r.detail)}</Text>}
            {r.who && <Text size={200} block>Who: {r.who}</Text>}
          </> },
          { key: 'status', label: 'Status', render: (r) => <>{r.status_label}{r.reviewed && <Text size={200} block className={s.muted}>{r.reviewed}</Text>}</> },
          { key: 'act', label: '', render: (r) => r.open && (r.mine
            ? <Text size={200} className={s.muted}>About your own entry: someone else marks it.</Text>
            : <div className={s.actions}>
              <Button size="small" icon={<ShieldCheckmarkRegular />} onClick={() => { setNote(''); setReview({ row: r, status: 'checked' }) }}>Checked</Button>
              <Button size="small" icon={<CheckmarkRegular />} onClick={() => { setNote(''); setReview({ row: r, status: 'fine' }) }}>Fine</Button>
            </div>) },
        ]} />
      {data && <Pager page={data.page} per={data.per} total={data.total} options={[10, 25, 50, 100]} onPage={(p) => set({ page: String(p) })} onPer={(n) => set({ per: String(n) })} />}
      {review && (
        <Ask title={review.status === 'checked' ? 'Checked: a real problem?' : 'Fine: nothing wrong?'} go={review.status === 'checked' ? 'Mark as checked' : 'Mark as fine'}
          ready={review.status === 'fine' || note.trim() !== ''} onClose={() => setReview(null)}
          run={() => api.reviewEntryCheck(review.row.id, review.status, note).then((x) => { setReview(null); say(x.message); setRefresh((n) => n + 1) })}>
          <div className={s.one}>
            <Text>{review.row.title}</Text>
            <TextField label={review.status === 'checked' ? 'What was found or done (needed)' : 'Why it is fine (optional)'} maxLength={500} value={note} onChange={setNote} />
          </div>
        </Ask>
      )}
    </div>
  )
}
