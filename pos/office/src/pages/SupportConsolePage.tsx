import { Button, Dialog, DialogActions, DialogBody, DialogContent, DialogSurface, DialogTitle, Dropdown, MessageBar, MessageBarBody, Option, SearchBox, Spinner, Text } from '@fluentui/react-components'
import { useEffect, useState } from 'react'
import { api, type SupportConsoleDetail, type SupportConsoleRow } from '../api'
import { DataTable } from '../list/DataTable'
import { PageHead, usePageStyles, when } from '../list/ListParts'
import { serialize, str, useQueryParams } from '../list/query'
import { useList } from '../list/useList'
import { Fact, ToneBadge, useProcStyles } from './ProcurementParts'

/** The badge colour of a client's state: failing and silent are red, warnings amber. */
export const stateTone = (state: string): string => ({ fail: 'danger', silent: 'danger', warning: 'warning', ok: 'success' } as Record<string, string>)[state] ?? 'subtle'

const CHECK_MARK: Record<string, string> = { ok: '✓', warning: '!', fail: '✗' }

/**
 * Licences → Support console, on the licence server only (owner 2026-10-23; restored 2026-12-03): every client
 * installation from its hourly health report, worst first — backups, disk, scheduler, tills with problems, open
 * problem reports, whether the owner let support in. A row opens the whole report. Only system health is shared,
 * never business figures, and each client can switch it off.
 */
export function SupportConsolePage() {
  const page = usePageStyles()
  const s = useProcStyles()
  const [params, set] = useQueryParams()
  const { data, loading, error } = useList(api.supportConsole, serialize({ q: str(params, 'q'), show: str(params, 'show') }))
  const [q, setQ] = useState(str(params, 'q'))
  const licence = str(params, 'licence')
  useEffect(() => {
    const t = setTimeout(() => { if (q !== str(params, 'q')) set({ q }) }, 300)
    return () => clearTimeout(t)
  }, [q]) // eslint-disable-line react-hooks/exhaustive-deps
  const show = str(params, 'show') === 'attention' ? 'attention' : 'all'
  const n = (k: string) => data?.counts[k] ?? 0
  return (
    <div className={page.page}>
      <PageHead title="Support console" hint="How each client's system is doing, from its hourly health report. Worst first: the client who needs a call is at the top." />
      <div className={s.bar}>
        <SearchBox className={s.search} placeholder="Client or reference" value={q} onChange={(_, d) => setQ(d.value)} aria-label="Search clients" />
        <Dropdown aria-label="Show" value={show === 'attention' ? 'Needs attention or not reporting' : 'Every client'} selectedOptions={[show]} style={{ minWidth: 250 }}
          onOptionSelect={(_, d) => set({ show: d.optionValue === 'attention' ? 'attention' : '' })}>
          <Option value="all">Every client</Option><Option value="attention">Needs attention or not reporting</Option>
        </Dropdown>
        {data && <Text className={s.muted}>{n('fail')} need attention · {n('silent')} not reporting · {n('warning')} warning · {n('ok')} OK · {n('none')} no reports</Text>}
      </div>
      {error && <MessageBar intent="error" style={{ marginBottom: 12 }}><MessageBarBody>{error}</MessageBarBody></MessageBar>}
      <DataTable<SupportConsoleRow & { id: string }> label="Support console" rows={(data?.rows ?? []).map((r) => ({ ...r, id: r.license_id }))} sort="" dir="desc" loading={loading}
        empty={q || show === 'attention' ? 'No client matches.' : 'No client licences yet.'} onSort={() => undefined} onOpen={(r) => set({ licence: r.license_id })}
        columns={[
          { key: 'client', label: 'Client', render: (r) => <>{r.client}<Text size={200} block font="monospace" className={s.muted}>{r.reference}</Text></> },
          { key: 'state', label: 'Now', render: (r) => <ToneBadge tone={stateTone(r.state)} label={r.label} /> },
          { key: 'problems', label: 'What', render: (r) => (r.problems.length ? r.problems.join(' · ') : '—') },
          { key: 'backups', label: 'Backups', render: (r) => r.backups ?? '—' },
          { key: 'open_reports', label: 'Open problems', end: true, render: (r) => (r.open_reports ? String(r.open_reports) : '—') },
          { key: 'access', label: 'Support access', render: (r) => (r.access ? <ToneBadge tone="warning" label={r.access} /> : '—') },
          { key: 'version', label: 'Version', render: (r) => r.version ?? '—' },
          { key: 'last', label: 'Last report', render: (r) => (r.last_report ? when(r.last_report) : 'Never') },
        ]} />
      {licence && <Report id={licence} onClose={() => set({ licence: '' })} />}
    </div>
  )
}

/** One installation's whole health report. */
function Report({ id, onClose }: { id: string; onClose: () => void }) {
  const s = useProcStyles()
  const [d, setD] = useState<SupportConsoleDetail | null>(null)
  const [err, setErr] = useState('')
  useEffect(() => {
    let live = true
    api.supportConsoleShow(id).then((x) => { if (live) setD(x) }, (e: unknown) => { if (live) setErr(e instanceof Error ? e.message : String(e)) })
    return () => { live = false }
  }, [id])
  return (
    <Dialog open onOpenChange={(_, x) => { if (!x.open) onClose() }}>
      <DialogSurface style={{ maxWidth: 860 }}>
        <DialogBody>
          <DialogTitle>{d ? `${d.client} · ${d.reference}` : 'Health report'}</DialogTitle>
          <DialogContent>
            {err && <MessageBar intent="error"><MessageBarBody>{err}</MessageBarBody></MessageBar>}
            {!d && !err && <Spinner size="small" label="Loading" />}
            {d && (
              <>
                <div className={s.facts}>
                  <Fact label="Now"><ToneBadge tone={stateTone(d.state)} label={d.label} /></Fact>
                  <Fact label="Last report">{d.last_report ? when(d.last_report) : 'Never'}</Fact>
                  <Fact label="Version">{d.version ?? '—'}</Fact>
                  <Fact label="Support access">{d.access ?? 'Closed'}</Fact>
                  <Fact label="Tills">{d.devices.active} active, {d.devices.with_problems} with problems</Fact>
                </div>
                {d.last_report === null ? <Text block className={s.muted} style={{ marginTop: 12 }}>No report yet: an older version, or the client switched sharing off (Setup → Settings → Security).</Text> : (
                  <>
                    <Text weight="semibold" block style={{ margin: '12px 0 4px' }}>Checks</Text>
                    <table aria-label="Checks" style={{ borderCollapse: 'collapse', fontSize: 14 }}><tbody>{d.checks.map((c) => (
                      <tr key={c.check}><td style={{ padding: '2px 8px 2px 0' }} aria-label={c.status}>{CHECK_MARK[c.status] ?? ''}</td>
                        <td style={{ padding: '2px 8px 2px 0', whiteSpace: 'nowrap' }}><b>{c.check}</b></td><td>{c.detail}</td></tr>
                    ))}</tbody></table>
                    {d.devices.problems.length > 0 && <><Text weight="semibold" block style={{ margin: '12px 0 4px' }}>Tills with problems</Text>
                      <ul style={{ margin: 0 }}>{d.devices.problems.map((p) => <li key={p}>{p}</li>)}</ul></>}
                    {d.reports.length > 0 && <><Text weight="semibold" block style={{ margin: '12px 0 4px' }}>Open problem reports</Text>
                      <ul style={{ margin: 0 }}>{d.reports.map((r) => <li key={r.number}><b>{r.number}</b> {r.summary}{r.opened_at && <Text className={s.muted}> · {when(r.opened_at)}</Text>}</li>)}</ul></>}
                  </>
                )}
              </>
            )}
          </DialogContent>
          <DialogActions><Button onClick={onClose}>Back</Button></DialogActions>
        </DialogBody>
      </DialogSurface>
    </Dialog>
  )
}
