import {
  Button, DrawerBody, DrawerHeader, DrawerHeaderTitle, makeStyles, MessageBar, MessageBarBody, OverlayDrawer, Spinner, Text, tokens,
} from '@fluentui/react-components'
import { ChevronLeftRegular, ChevronRightRegular, DismissRegular, OpenRegular } from '@fluentui/react-icons'
import { useEffect, useState } from 'react'
import { api, type ReportDetail } from '../api'
import { keepMoneyTogether } from '../home/format'
import { navigate } from '../nav'
import { ExportMenu } from './ExportMenu'
import { Cards } from './ListParts'
import { serialize, str, type Params } from './query'
import { ReportTable, TONE } from './ReportTables'

const useStyles = makeStyles({
  drawer: { width: 'min(900px, 100vw)', maxWidth: '100vw' },
  tools: { display: 'flex', alignItems: 'center', gap: '8px', flexWrap: 'wrap', padding: '4px 0 10px' },
  grow: { flex: '1 1 auto' },
  muted: { color: tokens.colorNeutralForeground3 },
  sub: { display: 'block', fontSize: tokens.fontSizeBase200, fontWeight: tokens.fontWeightRegular, color: tokens.colorNeutralForeground3 },
  body: { paddingBottom: '20px' },
})

/**
 * Which figure is open, kept in the address with the filters (?detail=month:2026-08): a reload, a bookmark, a link sent
 * to someone, or Back from a document opened in the panel shows the same panel again. `query` is the page's own filters,
 * so opening a panel does not load the page behind it again.
 */
export function useDetail(params: Params, set: (change: Params) => void) {
  const { detail: _, ...rest } = params
  return { detail: str(params, 'detail'), query: serialize(rest), open: (detail: string) => set({ detail }), close: () => set({ detail: '' }) }
}

/**
 * What is behind a figure (owner 2026-12-20: "allow click on a specific month to open the month details"): the same side
 * panel on every report — key figures against the time before, the figure split the other ways, and the documents it adds
 * up from, each opening its page. The arrows go to the month (or week) before and after; Export and Print give all of it.
 * Full width on a phone.
 */
export function DetailsPanel({ url, query, detail, onOpen, onClose }: { url: string; query: string; detail: string; onOpen: (detail: string) => void; onClose: () => void }) {
  const s = useStyles()
  const [data, setData] = useState<ReportDetail | null>(null)
  const [error, setError] = useState('')
  const [loading, setLoading] = useState(false)
  const full = `${query}${query ? '&' : ''}detail=${encodeURIComponent(detail)}`
  useEffect(() => {
    if (!detail) return
    const c = new AbortController()
    setLoading(true)
    setError('')
    api.reportDetail(url, full, c.signal).then(setData)
      .catch((e: unknown) => { if (!c.signal.aborted) { setData(null); setError(e instanceof Error ? e.message : String(e)) } })
      .finally(() => { if (!c.signal.aborted) setLoading(false) })
    return () => c.abort()
  }, [url, full, detail])
  const shown = detail ? data : null

  return (
    <OverlayDrawer open={detail !== ''} position="end" className={s.drawer} onOpenChange={(_, d) => { if (!d.open) { setData(null); onClose() } }}>
      <DrawerHeader>
        <DrawerHeaderTitle action={<Button appearance="subtle" aria-label="Close" icon={<DismissRegular />} onClick={() => { setData(null); onClose() }} />}>
          {shown?.title ?? 'Details'}
          {shown && <span className={s.sub}>{shown.period}</span>}
        </DrawerHeaderTitle>
      </DrawerHeader>
      <DrawerBody>
        <div className={s.body}>
          {shown && (
            <div className={s.tools}>
              {shown.prev && <Button size="small" icon={<ChevronLeftRegular />} onClick={() => onOpen(shown.prev!.detail)}>{shown.prev.label}</Button>}
              {shown.next && <Button size="small" icon={<ChevronRightRegular />} iconPosition="after" onClick={() => onOpen(shown.next!.detail)}>{shown.next.label}</Button>}
              {loading && <Spinner size="tiny" />}
              <span className={s.grow} />
              {shown.links.map((l) => <Button key={l.to} size="small" appearance="subtle" icon={<OpenRegular />} onClick={() => navigate(l.to)}>{l.label}</Button>)}
              <ExportMenu url={`${url}/export`} query={full} total={null} />
            </div>
          )}
          {error && <MessageBar intent="error"><MessageBarBody>{error}</MessageBarBody></MessageBar>}
          {!shown && !error && <Spinner label="Opening the details…" />}
          {shown && (
            <>
              <Cards items={shown.cards.map((c) => ({ label: c.label, value: <>{keepMoneyTogether(c.value)}{c.hint && <span className={s.sub}>{keepMoneyTogether(c.hint)}</span>}</>, tone: c.tone ? TONE[c.tone] : undefined }))} />
              {shown.note && <Text block size={200} className={s.muted} style={{ marginBottom: 10 }}>{shown.note}</Text>}
              {shown.tables.map((t) => <ReportTable key={t.title} table={t} caption onOpen={navigate} />)}
            </>
          )}
        </div>
      </DrawerBody>
    </OverlayDrawer>
  )
}
