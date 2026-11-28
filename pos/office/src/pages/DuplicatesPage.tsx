import { Button, Link, makeStyles, MessageBar, MessageBarBody, Spinner, Tab, TabList, Text, tokens } from '@fluentui/react-components'
import { MergeRegular } from '@fluentui/react-icons'
import { useEffect, useState } from 'react'
import { api, type MergeGroup, type MergeKind } from '../api'
import { MergeDialog, recordPath } from '../form/Merge'
import { PageHead, usePageStyles } from '../list/ListParts'
import { navigate } from '../nav'

const useStyles = makeStyles({
  tabs: { marginBottom: '12px' },
  group: { border: `1px solid ${tokens.colorNeutralStroke2}`, borderRadius: tokens.borderRadiusLarge, padding: '12px 14px', marginBottom: '10px', background: tokens.colorNeutralBackground1 },
  why: { color: tokens.colorNeutralForeground3, display: 'block', marginBottom: '6px' },
  row: { display: 'flex', flexWrap: 'wrap', alignItems: 'center', gap: '8px 12px', padding: '6px 0', borderTop: `1px solid ${tokens.colorNeutralStroke3}` },
  name: { flex: '1 1 220px', minWidth: 0 },
  muted: { color: tokens.colorNeutralForeground3 },
})

const KINDS: { kind: MergeKind; label: string }[] = [
  { kind: 'customer', label: 'Customers' }, { kind: 'supplier', label: 'Suppliers' }, { kind: 'product', label: 'Products' },
  { kind: 'category', label: 'Categories' }, { kind: 'brand', label: 'Brands' },
]

/**
 * System → Possible duplicates (owner 2026-11-28): records that look alike (the same name, or nearly; the same phone,
 * e-mail or TIN), in groups. Open each to compare; "Merge into…" keeps one, the oldest being offered first.
 */
export function DuplicatesPage() {
  const page = usePageStyles()
  const s = useStyles()
  const [kind, setKind] = useState<MergeKind>(() => (new URLSearchParams(location.search).get('kind') as MergeKind) || 'customer')
  const [groups, setGroups] = useState<MergeGroup[] | null>(null)
  const [error, setError] = useState('')
  const [done, setDone] = useState('')
  const [nonce, setNonce] = useState(0)
  const [merging, setMerging] = useState<{ record: { id: string; name: string }; keep: { id: string; name: string } } | null>(null)

  useEffect(() => {
    let live = true
    setGroups(null)
    setError('')
    api.mergeGroups(kind).then((r) => live && setGroups(r.groups)).catch((e: unknown) => live && setError(e instanceof Error ? e.message : String(e)))
    return () => { live = false }
  }, [kind, nonce])

  const choose = (k: MergeKind) => { setKind(k); setDone(''); history.replaceState(null, '', `/office/duplicates?kind=${k}`) }

  return (
    <div className={page.page}>
      <PageHead title="Possible duplicates" hint="Records that look like the same one entered twice: the same name (or nearly), phone, e-mail or TIN. Open them to compare; Merge keeps one, and the other's history stays readable from it." />
      <TabList className={s.tabs} selectedValue={kind} onTabSelect={(_, d) => choose(d.value as MergeKind)} aria-label="What to check">
        {KINDS.map((k) => <Tab key={k.kind} value={k.kind}>{k.label}</Tab>)}
      </TabList>
      {done && <MessageBar intent="success" style={{ marginBottom: 12 }}><MessageBarBody>{done}</MessageBarBody></MessageBar>}
      {error && <MessageBar intent="error" style={{ marginBottom: 12 }}><MessageBarBody>{error}</MessageBarBody></MessageBar>}
      {!groups && !error && <Spinner label="Looking for duplicates…" />}
      {groups && groups.length === 0 && <Text>Nothing looks duplicated here.</Text>}
      {groups && groups.length > 0 && <Text block className={s.muted} style={{ marginBottom: 10 }}>{groups.length} group{groups.length === 1 ? '' : 's'} to check.</Text>}
      {groups?.map((g) => (
        <section key={g.records.map((r) => r.id).join()} className={s.group} aria-label={`${g.records[0].name} and ${g.records.length - 1} more`}>
          <Text size={200} className={s.why}>{g.why[0].toUpperCase() + g.why.slice(1)}</Text>
          {g.records.map((r, i) => (
            <div key={r.id} className={s.row}>
              <span className={s.name}>
                <Link onClick={() => navigate(recordPath(kind, r.id, r.name))}>{r.name}</Link>
                {r.detail && <Text size={200} className={s.muted}> · {r.detail}</Text>}
                {r.created_at && <Text size={200} className={s.muted}> · added {new Date(r.created_at).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' })}</Text>}
              </span>
              <Button size="small" icon={<MergeRegular />} onClick={() => { setDone(''); setMerging({ record: r, keep: g.records[i === 0 ? 1 : 0] }) }}>Merge into…</Button>
            </div>
          ))}
        </section>
      ))}
      {merging && <MergeDialog kind={kind} record={merging.record} keep={merging.keep} onClose={() => setMerging(null)}
        onDone={(k) => { setDone(`Merged “${merging.record.name}” into “${k.name}”.`); setMerging(null); setNonce((n) => n + 1) }} />}
    </div>
  )
}
