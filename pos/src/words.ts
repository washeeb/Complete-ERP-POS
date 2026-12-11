/**
 * Counted words for messages people read: "1 line", "3 lines", "2 batches", "1 person" / "4 people"; never "line(s)".
 * The rules are ZionEX Platform's, shared with every ZionEX product (owner 2026-12-11); the package file is kept in
 * pos/packages, so installs and CI need no GitHub access. The till and the back office import from here.
 */
export { count, list, pluralOf, word } from '@washeeb/zionex-office-ui/words'
