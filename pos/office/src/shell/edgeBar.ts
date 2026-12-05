import { tokens, type GriffelStyle } from '@fluentui/react-components'

/**
 * A bar fixed to the bottom of a scrolling page (a form's save bar, the Ask box…). One rule for all of them, because a
 * bar written by hand with `position: sticky; bottom: 0` stops at the page's padding: it then "hangs" above the bottom
 * of the window with the page showing beneath and beside it (owner reports 2026-11-26 save bar, 2026-12-04 Ask box).
 * The page's own padding (its --zx-pad-* values, see list/ListParts `page`) is taken back so the bar is flush with the
 * bottom and both sides. `marginTop: 'auto'` keeps it at the foot of a short page too (the page is a flex column).
 * Give the element data-edge="bottom": the progress card then rises above it instead of covering its buttons.
 * npm run check:layout fails on any sticky bar that is not flush with the edge it sticks to.
 */
export const edgeBottom: GriffelStyle = {
  position: 'sticky', bottom: 'calc(-1 * var(--zx-pad-b, 0px))', zIndex: 3,
  marginTop: 'auto', marginInline: 'calc(-1 * var(--zx-pad-x, 0px))', marginBottom: 'calc(-1 * var(--zx-pad-b, 0px))',
  padding: '10px var(--zx-pad-x, 12px)', backgroundColor: tokens.colorNeutralBackground1,
  borderTop: `1px solid ${tokens.colorNeutralStroke2}`, boxShadow: '0 -4px 12px rgba(0,0,0,.06)',
}

/** The same at the top of a scrolling page (the Settings bar): flush with the top and both sides once scrolled. */
export const edgeTop: GriffelStyle = {
  position: 'sticky', top: 'calc(-1 * var(--zx-pad-t, 0px))', zIndex: 2,
  marginInline: 'calc(-1 * var(--zx-pad-x, 0px))', padding: '8px var(--zx-pad-x, 12px)',
  backgroundColor: tokens.colorNeutralBackground2, borderBottom: `1px solid ${tokens.colorNeutralStroke2}`,
}
