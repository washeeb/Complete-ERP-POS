import type { Bootstrap } from './types'

/**
 * The name customers see at this till: its industry's trading name (Company → Branding, per industry) or the company's.
 * When they differ, receipts print the legal name beneath it, with the TIN (owner 2026-11-28).
 */
export function tradeName(boot: Pick<Bootstrap, 'company' | 'brand'>): string {
  return boot.brand?.trading_name || boot.company.name
}

/** The legal name to print beneath the trading name, or null when the till shows the company's own name. */
export function legalBeneath(boot: Pick<Bootstrap, 'company' | 'brand'>): string | null {
  return boot.brand?.trading_name && boot.brand.trading_name !== boot.company.name ? boot.company.name : null
}
