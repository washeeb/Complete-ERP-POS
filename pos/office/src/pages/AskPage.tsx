import { Button, Input, makeStyles, MessageBar, MessageBarBody, Spinner, Table, TableBody, TableCell, TableHeader, TableHeaderCell, TableRow, Text,
  tokens, Tooltip } from '@fluentui/react-components'
import { ArrowDownloadRegular, ArrowResetRegular, ChartMultipleRegular, CheckmarkRegular, CopyRegular, SendRegular, SparkleRegular, TableRegular } from '@fluentui/react-icons'
import { type FormEvent, useEffect, useRef, useState } from 'react'
import { api, type AnswerTable, type AskAnswer, type AskData } from '../api'
import { progress } from '../connection'
import { HBars, TimeChart } from '../home/charts'
import { PageHead, usePageStyles } from '../list/ListParts'
import { edgeBottom } from '../shell/edgeBar'
import { chartOf, csvName, tableCsv, tableText } from './askChart'
import { useProcStyles } from './ProcurementParts'

const useStyles = makeStyles({
  quick: { display: 'flex', flexWrap: 'wrap', gap: '8px', marginBottom: '12px' },
  chat: { display: 'grid', gap: '12px', marginBottom: '12px' },
  user: { justifySelf: 'end', maxWidth: '80%', padding: '8px 12px', borderRadius: tokens.borderRadiusLarge, backgroundColor: tokens.colorBrandBackground2,
    fontWeight: tokens.fontWeightSemibold, overflowWrap: 'anywhere' },
  assistant: { padding: '10px 12px', borderRadius: tokens.borderRadiusLarge, border: `1px solid ${tokens.colorNeutralStroke2}`, backgroundColor: tokens.colorNeutralBackground1,
    overflowX: 'auto', minWidth: 0 },
  text: { whiteSpace: 'pre-wrap', lineHeight: '1.5', marginBottom: '6px', overflowWrap: 'anywhere' },
  notice: { display: 'block', color: tokens.colorNeutralForeground3, fontSize: tokens.fontSizeBase200, marginBottom: '6px' },
  table: { marginTop: '12px' },
  tableHead: { display: 'flex', alignItems: 'center', gap: '4px', flexWrap: 'wrap' },
  tableTitle: { flex: '1 1 auto', minWidth: 0 },
  chart: { marginTop: '8px', maxWidth: '760px' },
  cell: { position: 'relative' },
  bar: { position: 'absolute', left: 0, top: '20%', height: '60%', backgroundColor: tokens.colorBrandBackground2, borderRadius: '3px', zIndex: 0 },
  value: { position: 'relative', zIndex: 1 },
  foot: { display: 'flex', flexWrap: 'wrap', alignItems: 'center', gap: '6px', marginTop: '10px', paddingTop: '8px', borderTop: `1px solid ${tokens.colorNeutralStroke3}` },
  next: { color: tokens.colorNeutralForeground3, fontSize: tokens.fontSizeBase200, marginRight: '2px' },
  copy: { marginLeft: 'auto' },
  working: { display: 'flex', alignItems: 'center', gap: '8px', color: tokens.colorNeutralForeground2 },
  // The question box stays at the foot of the window, flush with its edges (owner 2026-12-04: it hung above the bottom
  // with the answers showing beneath it).
  ask: { ...edgeBottom, display: 'flex', gap: '8px', alignItems: 'center', '@media (max-width: 560px)': { flexWrap: 'wrap' } },
  input: { flex: '1 1 auto', minWidth: 0, '@media (max-width: 560px)': { flexBasis: '100%' } }, // a phone: the question gets the whole row
})

type Msg = { role: 'user' | 'assistant'; content: string; tables?: AnswerTable[]; notice?: string | null; suggestions?: string[] }

/** Saves a table as a CSV file that Excel opens (made in the browser: the figures are already on the page). */
function saveCsv(t: AnswerTable) {
  const url = URL.createObjectURL(new Blob([tableCsv(t)], { type: 'text/csv;charset=utf-8' }))
  const a = document.createElement('a')
  a.href = url
  a.download = csvName(t.title)
  document.body.appendChild(a)
  a.click()
  a.remove()
  setTimeout(() => URL.revokeObjectURL(url), 1000)
}

function Answer({ t }: { t: AnswerTable }) {
  const c = useStyles()
  const s = useProcStyles()
  const chart = chartOf(t)
  const [asChart, setAsChart] = useState(chart !== null)
  const share = t.columns.indexOf('Share')
  return (
    <div className={c.table}>
      <div className={c.tableHead}>
        <Text weight="semibold" className={c.tableTitle}>{t.title}</Text>
        {chart && (
          <Button size="small" appearance="subtle" icon={asChart ? <TableRegular /> : <ChartMultipleRegular />} onClick={() => setAsChart(!asChart)}>
            {asChart ? 'Show the table' : 'Show a chart'}
          </Button>
        )}
        {t.rows.length > 0 && (
          <Tooltip content="A file Excel opens, with these figures" relationship="description">
            <Button size="small" appearance="subtle" icon={<ArrowDownloadRegular />} onClick={() => saveCsv(t)}>Excel (CSV)</Button>
          </Tooltip>
        )}
      </div>
      {chart && asChart
        ? (
          <div className={c.chart} role="figure" aria-label={`${t.title}: ${chart.column}`}>
            <Text size={200} block className={s.muted}>{chart.column}{chart.kind === 'bars' && chart.of > chart.items.length ? ` — the ${chart.items.length} largest of ${chart.of}` : ''}</Text>
            {chart.kind === 'time'
              ? <TimeChart labels={chart.labels} series={[{ key: 'v', label: chart.column, values: chart.values }]} kind={chart.labels.length > 14 ? 'lines' : 'bars'}
                format={chart.format} formatAxis={(v) => chart.format(v).replace(/\.\d+/, '')} />
              : <HBars items={chart.items} format={chart.format} />}
          </div>
        )
        : (
          <Table size="small" aria-label={t.title}>
            <TableHeader><TableRow>{t.columns.map((h) => <TableHeaderCell key={h}>{h}</TableHeaderCell>)}</TableRow></TableHeader>
            <TableBody>
              {t.rows.length === 0 && <TableRow><TableCell colSpan={t.columns.length}><Text className={s.muted}>Nothing to show.</Text></TableCell></TableRow>}
              {t.rows.map((row, i) => (
                <TableRow key={i}>{row.map((v, j) => (
                  <TableCell key={j} className={c.cell}>
                    {j === share && <span className={c.bar} style={{ width: `${Math.min(100, parseFloat(String(v)) || 0)}%` }} />}
                    <span className={c.value}>{v ?? ''}</span>
                  </TableCell>
                ))}</TableRow>
              ))}
            </TableBody>
          </Table>
        )}
      {t.note && <Text size={200} block className={s.muted}>{t.note}</Text>}
    </div>
  )
}

/** Copies the answer and its tables (tab-separated: they paste into Excel as columns, or into a message). */
function CopyAnswer({ m }: { m: Msg }) {
  const c = useStyles()
  const [done, setDone] = useState(false)
  const text = [m.content, ...(m.tables ?? []).map(tableText)].filter((x) => x !== '').join('\n\n')
  if (text === '' || !navigator.clipboard) return null
  return (
    <Button size="small" appearance="subtle" className={c.copy} icon={done ? <CheckmarkRegular /> : <CopyRegular />}
      onClick={() => navigator.clipboard.writeText(text).then(() => { setDone(true); setTimeout(() => setDone(false), 2000) }).catch(() => undefined)}>
      {done ? 'Copied' : 'Copy'}
    </Button>
  )
}

/**
 * Insights → Ask your business (part 29): questions answered by "<product> Business Intelligence" from the reports the
 * person may already see, showing the figures they came from (the AI service behind it is not named here). The quick
 * questions always work, even without AI; a typed question goes with the chat so far. While it works the page shows
 * what it is doing; an answer offers a chart of its table, Copy, an Excel file and questions to ask next. New chat
 * starts again.
 */
export function AskPage() {
  const page = usePageStyles()
  const c = useStyles()
  const s = useProcStyles()
  const [d, setD] = useState<AskData | null>(null)
  const [error, setError] = useState('')
  const [chat, setChat] = useState<Msg[]>([])
  const [question, setQuestion] = useState('')
  const [busy, setBusy] = useState(false)
  const [step, setStep] = useState('')
  const end = useRef<HTMLDivElement>(null)
  useEffect(() => { api.askBusiness().then(setD).catch((e: unknown) => setError(e instanceof Error ? e.message : String(e))) }, [])
  useEffect(() => { end.current?.scrollIntoView?.({ behavior: 'smooth', block: 'end' }) }, [chat, busy])
  // What it is doing ("… is reading the sales figures"), from the same report as the progress card.
  useEffect(() => {
    if (!busy) { setStep(''); return }
    const poll = setInterval(() => { progress().then((p) => { if (p && !p.background && p.counted === false) setStep(p.label) }).catch(() => undefined) }, 1000)
    return () => clearInterval(poll)
  }, [busy])

  if (error && !d) return <div className={page.page}><MessageBar intent="error"><MessageBarBody>{error}</MessageBarBody></MessageBar></div>
  if (!d) return <div className={page.page}><Spinner label="Opening…" /></div>
  const name = d.name ?? 'Business Intelligence'
  const run = (label: string, call: Promise<AskAnswer>) => {
    setChat((o) => [...o, { role: 'user', content: label }])
    setBusy(true)
    call.then((r) => setChat((o) => [...o, { role: 'assistant', content: r.content, tables: r.tables, notice: r.notice, suggestions: r.suggestions ?? [] }]))
      .catch((e: unknown) => setChat((o) => [...o, { role: 'assistant', content: '', notice: e instanceof Error ? e.message : String(e) }]))
      .finally(() => setBusy(false))
  }
  const send = (q: string) => {
    q = q.trim()
    if (!q || busy) return
    const history = chat.filter((m) => m.content !== '').map((m) => ({ role: m.role, content: m.content }))
    setQuestion('')
    run(q, api.askQuestion(q, history))
  }
  const ask = (e: FormEvent) => { e.preventDefault(); send(question) }
  const last = chat.length - 1
  return (
    <div className={page.page}>
      <PageHead title="Ask your business" hint={`${name} answers from what you are allowed to see, and shows the figures it used.`} />
      {d.status && <MessageBar intent="warning" style={{ marginBottom: 12 }}><MessageBarBody>{d.status} The quick questions below always work.</MessageBarBody></MessageBar>}
      <div className={c.quick} role="group" aria-label="Quick questions">
        {d.quick.map((q) => <Button key={q.id} size="small" disabled={busy} onClick={() => run(q.label, api.askQuick(q.id))}>{q.label}</Button>)}
      </div>
      <div className={c.chat} aria-live="polite">
        {chat.length === 0 && <Text className={s.muted}>Ask about sales, stock, customers, suppliers or cash — for example “Which branch sold most this month?” or “What will run out at HQ this week?”.</Text>}
        {chat.map((m, i) => m.role === 'user'
          ? <div key={i} className={c.user}>{m.content}</div>
          : (
            <div key={i} className={c.assistant}>
              {m.content !== '' && <div className={c.text}>{m.content}</div>}
              {m.notice && <span className={c.notice}>{m.notice}</span>}
              {(m.tables ?? []).map((t, j) => <Answer key={j} t={t} />)}
              {(m.content !== '' || (m.tables ?? []).length > 0) && (
                <div className={c.foot}>
                  {i === last && (m.suggestions ?? []).length > 0 && <>
                    <span className={c.next}>Ask next:</span>
                    {m.suggestions!.map((q) => <Button key={q} size="small" shape="circular" icon={<SparkleRegular />} disabled={busy} onClick={() => send(q)}>{q}</Button>)}
                  </>}
                  <CopyAnswer m={m} />
                </div>
              )}
            </div>
          ))}
        {busy && <div className={c.working}><Spinner size="tiny" /><Text>{step ? `${step}…` : 'Working…'}</Text></div>}
        <div ref={end} />
      </div>
      <form className={c.ask} data-edge="bottom" aria-label="Ask" onSubmit={ask}>
        <Input className={c.input} aria-label="Your question" placeholder={`Ask ${name} about the business…`} maxLength={1000} value={question} onChange={(_, e) => setQuestion(e.value)} />
        <Button type="submit" appearance="primary" icon={<SendRegular />} disabled={busy || question.trim() === ''}>Ask</Button>
        {chat.length > 0 && <Button icon={<ArrowResetRegular />} disabled={busy} onClick={() => setChat([])}>New chat</Button>}
      </form>
    </div>
  )
}
