import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'

// The browser must not fill a saved sign-in into the new-user form (moved from the classic form's test, classic removal part 4).
describe('new-user form', () => {
  const src = readFileSync(resolve(__dirname, 'UserForm.tsx'), 'utf8')

  it('keeps saved sign-ins out of the username, e-mail and password boxes', () => {
    expect(src).toMatch(/label="Username"[^\n]*autoComplete="off"/)
    expect(src).toMatch(/label="E-mail"[^\n]*autoComplete="off"/)
    expect(src).toMatch(/type="password" autoComplete="new-password"/)
  })
})
