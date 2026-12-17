import { useEffect, useRef, useState } from 'react'
import { createPortal } from 'react-dom'
import { CLOSE_SLIP_SIGNATURES, closeSlipSections, type CloseSlip } from '../closeSlip'
import { printCloseSlip } from '../hardware'
import type { Bootstrap } from '../types'
import { tradeName } from '../tradeName'

/** The end-of-shift slip as it prints: also what the browser's print window shows. */
export function CloseSlipPaper({ slip, boot }: { slip: CloseSlip; boot: Bootstrap }) {
  return (
    <div className="receipt slip">
      <p className="center"><strong>{tradeName(boot)}</strong><br />{boot.branch.name}</p>
      <h2 className="center">SHIFT CLOSED</h2>
      {closeSlipSections(slip, boot).map((sec, i) => (
        <table key={sec.title || i} className="slip-rows">
          {sec.title && <caption className="slip-caption">{sec.title}</caption>}
          <tbody>
            {sec.rows.map(([label, value]) => <tr key={label}><th scope="row">{label}</th><td>{value}</td></tr>)}
            {sec.total && <tr className="slip-total"><th scope="row">{sec.total[0]}</th><td>{sec.total[1]}</td></tr>}
          </tbody>
        </table>
      ))}
      {CLOSE_SLIP_SIGNATURES.map((who) => <p key={who} className="signature">{who}<span className="sign-line" /></p>)}
    </div>
  )
}

/**
 * When the company prints a slip at each close (Settings → Tills and cash): it prints by itself once (receipt printer on
 * the desktop till, the print window in a browser), and "Print the close slip again" makes another copy.
 */
export function CloseSlipPrint({ slip, boot }: { slip: CloseSlip; boot: Bootstrap }) {
  const [printing, setPrinting] = useState(false)
  const [error, setError] = useState('')
  const started = useRef(false)

  async function print() {
    setError('')
    setPrinting(true)
    try {
      if (!(await printCloseSlip(slip, boot))) {
        document.body.classList.add('printing-slip')
        window.addEventListener('afterprint', () => document.body.classList.remove('printing-slip'), { once: true })
        window.print()
      }
    } catch (e) {
      setError(e instanceof Error ? e.message : String(e))
    } finally {
      setPrinting(false)
    }
  }

  useEffect(() => {
    if (started.current) return
    started.current = true
    const t = setTimeout(print, 50) // after the slip is on the page
    return () => clearTimeout(t)
  }, []) // eslint-disable-line react-hooks/exhaustive-deps

  return (
    <>
      {error && <p className="error" role="alert">{error}</p>}
      <button type="button" onClick={print} disabled={printing}>{printing ? 'Printing…' : 'Print the close slip again'}</button>
      {createPortal(<div className="slip-print" aria-hidden="true"><CloseSlipPaper slip={slip} boot={boot} /></div>, document.body)}
    </>
  )
}
