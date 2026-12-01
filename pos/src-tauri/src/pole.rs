//! Customer pole displays (owner 2026-11-29): the small two-line screen on a pole facing the customer (VFD or LCD,
//! 2 lines × 20 characters) on a serial (COM) port, USB-serial included. Most speak the Epson/CD5220 command set:
//! ESC @ resets, FF clears and puts the cursor home, then the characters fill line 1 and wrap onto line 2. Plain ASCII
//! only: the display has no ₵ or accents.

use std::io::Write;
use std::time::Duration;

/// Characters a line.
pub const WIDTH: usize = 20;

/// The bytes for two lines: reset, clear, then each line cut or padded to the width (so line 2 starts on line 2).
pub fn frame(line1: &str, line2: &str) -> Vec<u8> {
    let mut out = vec![0x1B, 0x40, 0x0C];
    out.extend(fit(line1));
    out.extend(fit(line2));
    out
}

/// ASCII only: the cedi sign becomes "GHS ", accents lose them, anything else a space; cut or padded to the width.
fn fit(s: &str) -> Vec<u8> {
    let mut text = String::new();
    for c in s.replace("GH₵", "GHS").replace('₵', "GHS").chars() {
        let plain = match c {
            'à' | 'á' | 'â' | 'ä' | 'ã' => 'a',
            'è' | 'é' | 'ê' | 'ë' => 'e',
            'ì' | 'í' | 'î' | 'ï' => 'i',
            'ò' | 'ó' | 'ô' | 'ö' | 'õ' => 'o',
            'ù' | 'ú' | 'û' | 'ü' => 'u',
            'ç' => 'c',
            'ñ' => 'n',
            '’' | '‘' => '\'',
            '–' | '—' => '-',
            '·' => '-',
            c if c.is_ascii() && !c.is_ascii_control() => c,
            _ => ' ',
        };
        text.push(plain);
    }
    let mut bytes: Vec<u8> = text.bytes().take(WIDTH).collect();
    bytes.resize(WIDTH, b' ');
    bytes
}

/// Send the two lines to the display on that port.
pub fn show(port: &str, baud: u32, line1: &str, line2: &str) -> Result<(), String> {
    let mut p = serialport::new(port, baud).timeout(Duration::from_millis(500)).open().map_err(|e| format!("Pole display on {port}: {e}"))?;
    p.write_all(&frame(line1, line2)).map_err(|e| format!("Pole display on {port}: {e}"))?;
    p.flush().map_err(|e| format!("Pole display on {port}: {e}"))
}

#[cfg(test)]
mod tests {
    use super::{frame, WIDTH};

    #[test]
    fn two_lines_of_twenty_after_reset_and_clear() {
        let f = frame("Milo 400g tin", "TOTAL      GH₵ 50.00");
        assert_eq!(&f[..3], &[0x1B, 0x40, 0x0C]);
        assert_eq!(f.len(), 3 + 2 * WIDTH);
        assert_eq!(&f[3..3 + WIDTH], b"Milo 400g tin       ");
        assert_eq!(&f[3 + WIDTH..], b"TOTAL      GHS 50.00");
    }

    #[test]
    fn plain_ascii_only_and_cut_to_the_width() {
        let f = frame("Café crème · très long nom de produit", "");
        assert_eq!(&f[3..3 + WIDTH], b"Cafe creme - tres lo");
        assert_eq!(&f[3 + WIDTH..], [b' '; WIDTH]);
    }
}
