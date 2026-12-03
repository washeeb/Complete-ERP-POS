### Security
- **IT and SyncLytics support stayed signed in to the new back office however long it was left alone.** The 15-minute idle sign-out only ran on the classic back office, which is switched off. Now the new back office signs them out after 15 minutes without a click or key, in every open tab. The page refreshing itself does not count as use. A page opened later goes to the sign-in page.
- **Computers were no longer recorded.** Each browser's lasting ID (Setup → Computers, the computer in the audit log) was only given out by the classic back office. The new back office and its sign-in page give it out again.
- **Laravel updated to 13.45** (security advisory GHSA-cq3g-fj94-c8p3, empty array key validation bypass).
