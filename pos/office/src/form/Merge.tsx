import { Link, MessageBar, MessageBarBody, Spinner, Text, tokens } from '@fluentui/react-components'
import { useEffect, useMemo, useState } from 'react'
import { api, type MergeBlock, type MergeKind, type MergeMatch } from '../api'
import { navigate } from '../nav'
import { Ask } from './Ask'
import { TextField } from './Fields'
import { SearchPicker, type Found } from './SearchPicker'

/**
 * Duplicates (owner 2026-11-28): "Merge into…" for products, suppliers, customers, categories and brands, the warning
 * while a record is typed that it looks like one already there, and the notes on a merged record's page.
 */

const NOUN: Record<MergeKind, string> = { product: 'product', supplier: 'supplier', customer: 'customer', category: 'category', brand: 'brand' }

/** Where a record of this kind opens. Categories and brands have no page of their own: their list, searched. */
export function recordPath(kind: MergeKind, id: string, name?: string): string {
  if (kind === 'category' || kind === 'brand') return `/office/${kind === 'category' ? 'categories' : 'brands'}${name ? `?q=${encodeURIComponent(name)}` : ''}`
  return `/office/${kind}s/${id}`
}

/**
 * Merge this record into another of the same kind: choose the one to keep (likely matches first), read what moves and
 * what must be settled first, give the reason. The copy is archived and points at the kept one; its history stays.
 */
export function MergeDialog({ kind, record, keep: initial, onClose, onDone }: {
  kind: MergeKind; record: { id: string; name: string }; keep?: { id: string; name: string } | null; onClose: () => void; onDone: (keep: { id: string; name: string }) => void
}) {
  const [keep, setKeep] = useState<Found | null>(initial ? { id: initial.id, label: initial.name } : null)
  const [preview, setPreview] = useState<{ moves: string[]; blockers: string[] } | null>(null)
  const [reason, setReason] = useState('Created twice')
  const search = useMemo(() => api.mergeCandidates(kind, record.id), [kind, record.id])
  useEffect(() => {
    setPreview(null)
    if (!keep) return
    let live = true
    api.mergePreview(kind, record.id, keep.id).then((p) => live && setPreview(p)).catch((e: unknown) => live && setPreview({ moves: [], blockers: [e instanceof Error ? e.message : String(e)] }))
    return () => { live = false }
  }, [kind, record.id, keep])
  const noun = NOUN[kind]
  return (
    <Ask title={`Merge “${record.name}” into another ${noun}`} go="Merge" width={620} onClose={onClose}
      ready={!!keep && !!preview && preview.blockers.length === 0 && reason.trim().length >= 3}
      run={async () => { const r = await api.merge(kind, record.id, keep!.id, reason.trim()); onDone(r.keep) }}>
      <Text block style={{ marginBottom: 10 }}>Choose the {noun} to keep. “{record.name}” is then archived and marked as merged into it; its past documents stay on it and can be opened from the kept {noun}.</Text>
      <SearchPicker label={`The ${noun} to keep`} required value={keep?.id ?? ''} text={keep?.label ?? null} onChange={setKeep} search={search}
        placeholder="Type a name (likely duplicates are offered first)" />
      {keep && !preview && <Spinner size="tiny" label="Checking…" style={{ marginTop: 10 }} />}
      {preview && preview.blockers.length > 0 && (
        <MessageBar intent="warning" style={{ marginTop: 10 }}><MessageBarBody>
          <Text weight="semibold" block>First:</Text>
          <ul style={{ margin: '4px 0 0', paddingLeft: 18 }}>{preview.blockers.map((b) => <li key={b}>{b}</li>)}</ul>
        </MessageBarBody></MessageBar>
      )}
      {preview && preview.blockers.length === 0 && (
        <div style={{ marginTop: 10 }}>
          <Text weight="semibold" block>What happens</Text>
          <ul style={{ margin: '4px 0 0', paddingLeft: 18 }}>{preview.moves.map((m) => <li key={m}>{m}</li>)}</ul>
        </div>
      )}
      <div style={{ marginTop: 10 }}><TextField label="Why" required value={reason} maxLength={200} onChange={setReason} /></div>
    </Ask>
  )
}

/**
 * While a record is typed: the ones already there that look like it (same phone, e-mail, TIN or barcode, the same or a
 * nearly-same name), with a link to open each. Never stops the save: two shops may share a name.
 */
export function SimilarWarning({ kind, fields, except }: { kind: MergeKind; fields: Record<string, string | null | undefined>; except?: string | null }) {
  const [matches, setMatches] = useState<MergeMatch[]>([])
  const key = JSON.stringify(fields)
  useEffect(() => {
    const f = JSON.parse(key) as Record<string, string | null | undefined>
    if (!Object.values(f).some((v) => (v ?? '').trim().length >= 3)) { setMatches([]); return }
    const ctl = new AbortController()
    const t = setTimeout(() => api.mergeSimilar(kind, { ...f, except: except ?? null }, ctl.signal).then((r) => setMatches(r.matches)).catch(() => undefined), 400)
    return () => { clearTimeout(t); ctl.abort() }
  }, [kind, key, except])
  if (!matches.length) return null
  return (
    <MessageBar intent="warning" role="status" style={{ marginBottom: 12 }}><MessageBarBody>
      <Text weight="semibold" block>This looks like {matches.length === 1 ? `a ${NOUN[kind]}` : `${NOUN[kind]}s`} you already have:</Text>
      <ul style={{ margin: '4px 0 0', paddingLeft: 18 }}>
        {matches.map((m) => (
          <li key={m.id}><Link onClick={() => window.open(recordPath(kind, m.id, m.name), '_blank', 'noopener')}>{m.name}</Link>
            {m.detail ? ` · ${m.detail}` : ''} <span style={{ color: tokens.colorNeutralForeground3 }}>({m.why})</span></li>
        ))}
      </ul>
      <Text size={200} block style={{ marginTop: 4 }}>Open it to use it instead. If this is really a different {NOUN[kind]}, carry on.</Text>
    </MessageBarBody></MessageBar>
  )
}

/** On a record's page: merged into another (open that one), or others merged into it (their history). */
export function MergeNotes({ kind, block }: { kind: MergeKind; block?: MergeBlock | null }) {
  if (!block || (!block.into && block.from.length === 0)) return null
  return (
    <MessageBar intent="info" style={{ marginBottom: 12 }}><MessageBarBody>
      {block.into
        ? <>Merged into <Link onClick={() => navigate(recordPath(kind, block.into!.id, block.into!.name))}>{block.into.name}</Link>. Its past documents stay here.</>
        : <>Merged into this {NOUN[kind]}: {block.from.map((f, i) => <span key={f.id}>{i > 0 && ', '}<Link onClick={() => navigate(recordPath(kind, f.id, f.name))}>{f.name}</Link>{f.detail ? ` (${f.detail})` : ''}</span>)}. Their past documents stay on them.</>}
    </MessageBarBody></MessageBar>
  )
}
