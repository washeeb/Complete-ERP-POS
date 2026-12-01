## Pole display
- **Epson/CD5220 command set** (reset, clear, 40 characters across two lines): the one most 2×20 pole displays sold locally speak; no driver needed.
- **The till formats the lines, the desktop app only writes bytes:** the wording follows the customer screen's moments and is tested in TypeScript; the Rust side stays a thin, tested byte writer.
- **Independent of the customer screen:** a shop may have a pole display, a monitor, or both.
- **ASCII only, GHS for ₵:** these displays have no cedi sign.
