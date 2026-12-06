import type { ReactNode } from 'react'

/**
 * What an industry module adds to the back office (office/src/modules/<Name>/): routes.ts lists its pages' addresses and
 * the classic addresses that open them, pages.tsx draws them. Shared code finds them with import.meta.glob and never
 * imports a module's file by name, so an edition built without a module folder simply has none of its pages
 * (codeRules.test.ts keeps it that way). The server's side of a module is in server/modules/<Name>.
 */
export const APP = '/office'

export const UUID = '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}'

/**
 * One page: its address (an id, if any, is the first group), the classic page it stands for (menu area, favourites), and
 * for a list page its title (a record's page names itself through onTitle).
 */
export type ModulePage = { key: string; path: RegExp; admin: (id: string | null) => string; title?: string }

/** A classic back-office address and the module page it opens now. */
export type ModuleRebuilt = { admin: RegExp; app: (m: RegExpMatchArray, query: URLSearchParams) => string }

export type ModuleRoutes = { pages: ModulePage[]; rebuilt: ModuleRebuilt[] }

export type ModulePageProps = { id: string | null; onTitle: (title: string) => void }

/** Each page key's screen. */
export type ModulePages = Record<string, (props: ModulePageProps) => ReactNode>
