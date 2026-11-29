## Customer screen
- **Same app, second window** (`?display=customer`) rather than a separate program: it gets the till's brand and image cache, works offline, and updates with every till release.
- **Local channel only** (BroadcastChannel + localStorage): nothing goes through the server; the screen cannot show another till's sale.
- **"Paid" is what the customer handed over** (applied + change), as customers count it; the till's own figures are unchanged.
- **Desktop till opens it itself** on the chosen monitor at start; the browser till needs a click (browsers block self-opened windows) and F11.
- **Free** (owner).
