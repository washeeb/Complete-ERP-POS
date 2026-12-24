# Demo till in one click; duplicate demo tills (2026-12-24)

**Found.** Setup → Devices in the demo listed every till twice. `DemoPairings` treats any active device enrolled after the last build as the presenter's; the build's own tills once matched, and each restore stamps `enrolled_at = now()`, so they were copied into every rebuild. The presenter's real pairings are the only ones that have called in (`last_seen_at`).

**Asked.** Can the existing demo tills be used without making a new one? No: an enrolled device never enrols again (that is what stops a copied browser posing as a till), and the build throws their keys away.

**Decided (owner, 2026-12-24).** A one-click "Open this branch's till" on the demo sign-in page, demo only, on the pages that already hand out the demo's sign-ins. The till accepts `#pair=CODE` anywhere (it is only the code typed for you), but forgets an existing pairing only in the demo with nothing unsent.
