import { Button, Input, Link, makeStyles, Popover, PopoverSurface, PopoverTrigger, Text, tokens, Tooltip } from '@fluentui/react-components'
import { CalculatorRegular } from '@fluentui/react-icons'
import { useState } from 'react'
import { calculate } from '../calc'

const KEYS = ['C', '(', ')', '⌫', '7', '8', '9', '÷', '4', '5', '6', '×', '1', '2', '3', '−', '0', '.', '%', '+']

const useStyles = makeStyles({
  panel: { width: '16rem', display: 'flex', flexDirection: 'column', gap: tokens.spacingVerticalS },
  input: { textAlign: 'right', fontFamily: tokens.fontFamilyMonospace },
  result: { textAlign: 'right', minHeight: '1.4em', fontFamily: tokens.fontFamilyMonospace },
  keys: { display: 'grid', gridTemplateColumns: 'repeat(4, 1fr)', gap: tokens.spacingHorizontalXS },
  key: { minWidth: 0 },
  equals: { gridColumn: 'span 4' },
})

/** The calculator in the top bar, for everyone (as in the classic back office): + − × ÷, brackets, percent, Copy result. */
export function Calculator({ dark = false }: { dark?: boolean }) {
  const s = useStyles()
  const [sum, setSum] = useState('')
  const [error, setError] = useState('')
  let result: number | null = null
  try { result = calculate(sum) } catch { result = null }

  const press = (k: string) => {
    setError('')
    if (k === 'C') setSum('')
    else if (k === '⌫') setSum(sum.slice(0, -1))
    else setSum(sum + k)
  }
  const equals = () => {
    try {
      const r = calculate(sum)
      setSum(r === null ? '' : String(r))
      setError('')
    } catch (e) { setError(e instanceof Error ? e.message : 'Check the sum') }
  }

  return (
    <Popover positioning="below-end" trapFocus>
      <PopoverTrigger disableButtonEnhancement>
        <Tooltip content="Calculator" relationship="label">
          <Button appearance="subtle" icon={<CalculatorRegular />} style={dark ? { color: 'inherit' } : undefined} />
        </Tooltip>
      </PopoverTrigger>
      <PopoverSurface aria-label="Calculator">
        <div className={s.panel}>
          <Input className={s.input} value={sum} inputMode="decimal" placeholder="0" aria-label="Sum" autoFocus
            onChange={(_, d) => { setSum(d.value); setError('') }} onKeyDown={(e) => { if (e.key === 'Enter') { e.preventDefault(); equals() } }} />
          <Text className={s.result} role="status">
            {error || (result !== null ? `= ${result.toLocaleString('en-GB', { maximumFractionDigits: 6 })}` : '')}
          </Text>
          <div className={s.keys}>
            {KEYS.map((k) => <Button key={k} className={s.key} size="small" onClick={() => press(k)}>{k}</Button>)}
            <Button className={s.equals} appearance="primary" onClick={equals}>=</Button>
          </div>
          {result !== null && <Link onClick={() => void navigator.clipboard?.writeText(String(result))}>Copy result</Link>}
        </div>
      </PopoverSurface>
    </Popover>
  )
}
