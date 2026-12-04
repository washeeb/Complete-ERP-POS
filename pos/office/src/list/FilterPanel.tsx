import {
  Button, DrawerBody, DrawerFooter, DrawerHeader, DrawerHeaderTitle, makeStyles, OverlayDrawer, tokens,
} from '@fluentui/react-components'
import { DismissRegular, FilterRegular } from '@fluentui/react-icons'
import { useState, type ReactNode } from 'react'
import { api } from '../api'
import { SearchPicker } from '../form/SearchPicker'

const useStyles = makeStyles({
  drawer: { width: 'min(400px, 100vw)' },
  body: {
    display: 'flex', flexDirection: 'column', gap: '12px', paddingBottom: '16px',
    // Every field takes the panel's width and may shrink: nothing runs past the right edge (2026-12-03).
    '& .fui-Field': { minWidth: 0 },
    '& .fui-Input, & .fui-Dropdown, & .fui-Combobox, & .fui-Select': { minWidth: 0, width: '100%', maxWidth: '100%' },
  },
  foot: { display: 'flex', justifyContent: 'space-between', gap: '8px', borderTop: `1px solid ${tokens.colorNeutralStroke2}`, paddingTop: '12px' },
  pair: { display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(140px, 1fr))', gap: '8px', '& > *': { minWidth: 0 } },
  hint: { color: tokens.colorNeutralForeground3, fontSize: tokens.fontSizeBase200, margin: 0 },
})

/**
 * The Filters button and its panel, the same on every list (2026-12-03): a side panel that fits any phone or screen,
 * scrolls when long, and keeps Clear all and Apply always in view. The list's own fields go inside; nothing is applied
 * until Apply, so a half-chosen filter never reloads the list.
 */
export function FilterPanel({ count, onOpen, onClear, onApply, children, title = 'Filters', label }: {
  count: number; onOpen?: () => void; onClear: () => void; onApply: () => void; children: ReactNode; title?: string; label?: string
}) {
  const s = useStyles()
  const [open, setOpen] = useState(false)
  const close = () => setOpen(false)
  return (
    <>
      <Button icon={<FilterRegular />} onClick={() => { onOpen?.(); setOpen(true) }}>{label ?? `Filters${count ? ` (${count})` : ''}`}</Button>
      <OverlayDrawer open={open} position="end" className={s.drawer} onOpenChange={(_, d) => setOpen(d.open)}>
        <DrawerHeader>
          <DrawerHeaderTitle action={<Button appearance="subtle" aria-label="Close" icon={<DismissRegular />} onClick={close} />}>{title}</DrawerHeaderTitle>
        </DrawerHeader>
        <DrawerBody>
          <form className={s.body} id="zx-filters" onSubmit={(e) => { e.preventDefault(); onApply(); close() }}>{children}</form>
        </DrawerBody>
        <DrawerFooter className={s.foot}>
          <Button onClick={() => { onClear(); close() }}>Clear all</Button>
          <Button appearance="primary" type="submit" form="zx-filters">Apply</Button>
        </DrawerFooter>
      </OverlayDrawer>
    </>
  )
}

/** Two short fields side by side (from–to), one above the other when the panel is narrow. */
export function FilterPair({ children }: { children: ReactNode }) {
  return <div className={useStyles().pair}>{children}</div>
}

/** A line of help under a field. */
export function FilterHint({ children }: { children: ReactNode }) {
  return <p className={useStyles().hint}>{children}</p>
}

/**
 * For document lists without a Filters panel of their own (counts, transfers, orders…): an "Item" button with the same
 * panel, holding only "With this item". The button names the item while it filters.
 */
export function ItemFinder({ params, onApply }: { params: Record<string, string | string[]>; onApply: (p: Record<string, string>) => void }) {
  const one = (k: string) => { const v = params[k]; return typeof v === 'string' ? v : '' }
  const [f, setF] = useState({ item: one('item'), item_name: one('item_name') })
  const active = one('item') !== ''
  return (
    <FilterPanel title="Find by item" label={active ? `Item: ${one('item_name') || 'chosen'}` : 'Item'} count={0} onOpen={() => setF({ item: one('item'), item_name: one('item_name') })}
      onClear={() => onApply({ item: '', item_name: '' })} onApply={() => onApply(f)}>
      <ItemFilter id={f.item} name={f.item_name} onChange={(item, name) => setF({ item, item_name: name })} />
      <FilterHint>Shows only the documents with this item on a line.</FilterHint>
    </FilterPanel>
  )
}

/**
 * "With this item": type part of a name or SKU, or scan a barcode, and pick. Keeps the id and the name (the name only so
 * the chip above the list can say which item, also after a reload).
 */
export function ItemFilter({ id, name, onChange, label = 'With this item' }: {
  id: string; name: string; onChange: (id: string, name: string) => void; label?: string
}) {
  return (
    <div>
      <SearchPicker label={label} value={id} text={name || null} placeholder="Name, SKU or scan a barcode" search={api.findProducts}
        onChange={(f) => onChange(f?.id ?? '', f?.label ?? '')} />
      {id && <Button appearance="transparent" size="small" onClick={() => onChange('', '')}>Any item</Button>}
    </div>
  )
}
