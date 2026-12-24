import { Badge, Button, Input, Menu, MenuItem, MenuList, MenuPopover, MenuTrigger, MessageBar, MessageBarBody, Spinner, Tab, Table, TableBody, TableCell, TableHeader, TableHeaderCell, TableRow, TabList, Text } from '@fluentui/react-components'
import { AddRegular, CopyRegular, MoreHorizontalRegular } from '@fluentui/react-icons'
import { useState } from 'react'
import { api, type ClockDeviceRow, type ClockFileLook } from '../api'
import { Ask } from '../form/Ask'
import { Choose, TextField, Toggle, useFieldStyles } from '../form/Fields'
import { Pager } from '../list/DataTable'
import { ExportMenu } from '../list/ExportMenu'
import { PageHead, usePageStyles } from '../list/ListParts'
import { serialize, str, useQueryParams } from '../list/query'
import { useList } from '../list/useList'
import { Panel, useProcStyles } from './ProcurementParts'

/** Brands this server only asks (never send by themselves). */
const ASKED = ['suprema', 'anviz']
const TABS: [string, string][] = [['', 'Devices'], ['scans', 'Scans'], ['file', 'Bring in a file']]
const TONE: Record<ClockDeviceRow['state'], 'success' | 'warning' | 'danger' | 'informative' | 'subtle'> = { ok: 'success', quiet: 'warning', error: 'danger', waiting: 'informative', off: 'subtle' }
const COLUMNS: [string, string][] = [['number', 'Person\'s number'], ['time', 'Time (or date and time)'], ['date', 'Date (when the time is on its own)'], ['state', 'In / out (optional)']]

type DeviceForm = { id: string | null; name: string; brand: string; branch_id: string; connection: string; serial_no: string; host: string; port: string; username: string; password: string
  allowed_ip: string; time_zone: string; kind_from: string; is_active: boolean; has_password: boolean }

/**
 * HR & payroll → Clock-in devices (paid add-on): the face, fingerprint and card terminals, how each is doing and what to
 * type into it; the scans they sent, with numbers nobody has yet to give to an employee; and a file of scans from any
 * brand. Only the person's number and the time are kept, never a fingerprint or a face.
 */
export function ClockDevicesPage() {
  const page = usePageStyles()
  const s = useProcStyles()
  const f = useFieldStyles()
  const [params, set] = useQueryParams()
  const [refresh, setRefresh] = useState(0)
  const tab = TABS.some(([k]) => k === str(params, 'tab')) ? str(params, 'tab') : ''
  const { data, error } = useList(api.clockDevices, '', refresh)
  const scanQuery = serialize({ status: str(params, 'status'), device: str(params, 'device'), from: str(params, 'from'), to: str(params, 'to'), q: str(params, 'q'), page: str(params, 'page'), per: str(params, 'per') })
  const scans = useList(tab === 'scans' ? api.clockScans : async () => null, scanQuery, refresh)
  const [done, setDone] = useState('')
  const [device, setDevice] = useState<DeviceForm | null>(null)
  const [setup, setSetup] = useState<ClockDeviceRow | null>(null)
  const [link, setLink] = useState<{ number: string; employee: string; name: string } | null>(null)
  const [archiving, setArchiving] = useState<ClockDeviceRow | null>(null)
  const [why, setWhy] = useState('')
  const [file, setFile] = useState<File | null>(null)
  const [branch, setBranch] = useState('')
  const [columns, setColumns] = useState<Record<string, string>>({})
  const [headings, setHeadings] = useState<string[]>([])
  const [look, setLook] = useState<ClockFileLook | null>(null)
  const [busy, setBusy] = useState(false)
  const [fileError, setFileError] = useState('')

  if (!data) return <div className={page.page}>{error ? <MessageBar intent="error"><MessageBarBody>{error}</MessageBarBody></MessageBar> : <Spinner label="Opening the clock-in devices…" />}</div>
  const finish = (x: { message: string }) => { setDevice(null); setLink(null); setArchiving(null); setDone(x.message); setRefresh((n) => n + 1) }
  const open = (fn: () => void) => { setDone(''); setWhy(''); fn() }
  const act = (d: ClockDeviceRow, action: string) => { setDone(''); void api.clockDeviceAction(d.id, action).then(finish).catch((e: Error) => setDone(e.message)) }
  const edit = (d: ClockDeviceRow | null) => open(() => setDevice(d ? { id: d.id, ...d.values, password: '' }
    : { id: null, name: '', brand: data.brands[0]?.id ?? '', branch_id: data.branches[0]?.id ?? '', connection: 'push', serial_no: '', host: '', port: '', username: '', password: '',
      allowed_ip: '', time_zone: '', kind_from: 'device', is_active: true, has_password: false }))
  const readFile = (preview: boolean) => {
    if (!file || !branch) return
    setBusy(true); setFileError(''); setDone('')
    api.clockFile(file, branch, preview, columns)
      .then((r) => { if (preview) setLook(r); else { setLook(null); setFile(null); setDone(r.message ?? 'Brought in.'); setRefresh((n) => n + 1) } })
      .catch((e: Error & { headings?: string[] }) => { setLook(null); setFileError(e.message); if (e.headings?.length) setHeadings(e.headings) })
      .finally(() => setBusy(false))
  }
  const fetchable = (d: ClockDeviceRow) => d.brand !== 'zkteco' && d.connection !== 'push' && !d.archived

  return (
    <div className={page.page}>
      <PageHead title="Clock-in devices" hint="Face, fingerprint and card terminals send each scan to the timesheets. Only the person's number and the time are kept." />
      <TabList selectedValue={tab} onTabSelect={(_, d) => { setDone(''); set({ tab: String(d.value), page: '' }) }} style={{ marginBottom: 12, flexWrap: 'wrap' }}>
        {TABS.filter(([k]) => k !== 'file' || data.can_manage).map(([k, l]) => <Tab key={k || 'devices'} value={k}>{l}{k === 'scans' && data.waiting.length > 0 ? ` (${data.waiting.length} to link)` : ''}</Tab>)}
      </TabList>
      {done && <MessageBar intent="success" style={{ marginBottom: 12 }}><MessageBarBody>{done}</MessageBarBody></MessageBar>}

      {tab === '' && (
        <Panel title="Devices" about={data.brands.length ? 'Each device sends its scans here, or this server asks it (a device in the same building). Give each person the same number on the device as their clock-in number here.'
          : 'No brand is switched on here yet: each is switched on once it has been proven on a real device. Bring in files of scans from any device meanwhile.'}
          actions={data.can_manage && data.brands.length > 0 && <Button appearance="primary" icon={<AddRegular />} onClick={() => edit(null)}>Add a device</Button>}>
          <Table size="small" aria-label="Devices" style={{ minWidth: 720 }}>
            <TableHeader><TableRow><TableHeaderCell>Device</TableHeaderCell><TableHeaderCell>Branch</TableHeaderCell><TableHeaderCell>How it is doing</TableHeaderCell><TableHeaderCell>Last scan</TableHeaderCell>
              <TableHeaderCell style={{ textAlign: 'right' }}>Today</TableHeaderCell><TableHeaderCell style={{ width: 60 }} /></TableRow></TableHeader>
            <TableBody>
              {data.devices.length === 0 && <TableRow><TableCell colSpan={6}><Text className={s.muted}>No devices yet.</Text></TableCell></TableRow>}
              {data.devices.map((d) => (
                <TableRow key={d.id} style={d.archived ? { opacity: 0.6 } : undefined}>
                  <TableCell><Text weight="semibold" block>{d.name}</Text><Text size={200} className={s.muted}>{d.brand_label} · {d.connection_label}{d.about.length ? ` · ${d.about.join(', ')}` : ''}</Text></TableCell>
                  <TableCell>{d.branch}</TableCell>
                  <TableCell><Badge appearance="tint" color={TONE[d.state]}>{d.state_label}</Badge>
                    {d.last_seen && <Text size={200} block className={s.muted}>Last heard {d.last_seen}</Text>}
                    {d.state === 'error' && d.error && <Text size={200} block style={{ color: 'var(--colorPaletteRedForeground1)' }}>{d.error}</Text>}</TableCell>
                  <TableCell>{d.last_scan ?? <Text className={s.muted}>None yet</Text>}</TableCell>
                  <TableCell style={{ textAlign: 'right' }}>{d.today}</TableCell>
                  <TableCell>{data.can_manage && (
                    <Menu><MenuTrigger disableButtonEnhancement><Button size="small" appearance="subtle" icon={<MoreHorizontalRegular />} aria-label={`Act on ${d.name}`} /></MenuTrigger>
                      <MenuPopover><MenuList>
                        {!d.archived && <MenuItem onClick={() => open(() => setSetup(d))}>What to type into it</MenuItem>}
                        {!d.archived && <MenuItem onClick={() => edit(d)}>Change</MenuItem>}
                        {fetchable(d) && <MenuItem onClick={() => act(d, 'test')}>Test the connection</MenuItem>}
                        {fetchable(d) && <MenuItem onClick={() => act(d, 'fetch')}>Ask it for scans now</MenuItem>}
                        {!d.archived && d.brand === 'hikvision' && d.connection !== 'fetch' && <MenuItem onClick={() => act(d, 'new_address')}>Make a new address</MenuItem>}
                        {!d.archived ? <MenuItem onClick={() => open(() => setArchiving(d))}>Archive</MenuItem> : <MenuItem onClick={() => act(d, 'restore')}>Restore</MenuItem>}
                      </MenuList></MenuPopover></Menu>)}</TableCell>
                </TableRow>
              ))}
            </TableBody>
          </Table>
        </Panel>
      )}

      {tab === 'scans' && (
        <>
          {data.waiting.length > 0 && (
            <Panel title="Numbers nobody has yet" about="Scans with a number no employee has. Give the number to the person: their scans then count, in order.">
              <Table size="small" aria-label="Numbers nobody has yet" style={{ minWidth: 560 }}>
                <TableHeader><TableRow><TableHeaderCell>Number</TableHeaderCell><TableHeaderCell>Name on the device</TableHeaderCell><TableHeaderCell style={{ textAlign: 'right' }}>Scans</TableHeaderCell><TableHeaderCell>Last</TableHeaderCell><TableHeaderCell /></TableRow></TableHeader>
                <TableBody>{data.waiting.map((w) => (
                  <TableRow key={w.number}>
                    <TableCell><Text weight="semibold">{w.number}</Text></TableCell><TableCell>{w.name || <Text className={s.muted}>—</Text>}</TableCell>
                    <TableCell style={{ textAlign: 'right' }}>{w.scans}</TableCell><TableCell>{w.last}</TableCell>
                    <TableCell style={{ textAlign: 'right' }}>{data.can_manage && <Button size="small" onClick={() => open(() => setLink({ number: w.number, employee: '', name: w.name }))}>Give to an employee</Button>}</TableCell>
                  </TableRow>))}</TableBody>
              </Table>
            </Panel>
          )}
          <Panel title="Scans" about={`Times are ${data.zone}. A repeat (the same person within two minutes) is kept but not counted.`}
            actions={<ExportMenu url="/office-api/clock-devices/scans/export" query={scanQuery} total={scans.data?.total ?? null} />}>
            <div className={s.actions} style={{ flexWrap: 'wrap', marginBottom: 10 }}>
              <Input placeholder="Number or name" value={str(params, 'q')} onChange={(_, v) => set({ q: v.value, page: '' })} style={{ minWidth: 180 }} aria-label="Number or name" />
              <Choose label="" placeholder="Every device" options={[...data.devices.map((d) => ({ id: d.id, label: d.name })), { id: 'file', label: 'Files' }]} value={str(params, 'device')} onChange={(v) => set({ device: v, page: '' })} />
              <Choose label="" placeholder="Every scan" options={data.statuses} value={str(params, 'status')} onChange={(v) => set({ status: v, page: '' })} />
              <TextField label="" type="date" value={str(params, 'from')} onChange={(v) => set({ from: v, page: '' })} />
              <TextField label="" type="date" value={str(params, 'to')} onChange={(v) => set({ to: v, page: '' })} />
            </div>
            {scans.error && <MessageBar intent="error"><MessageBarBody>{scans.error}</MessageBarBody></MessageBar>}
            {!scans.data ? <Spinner size="small" /> : (
              <>
                <Table size="small" aria-label="Scans" style={{ minWidth: 720 }}>
                  <TableHeader><TableRow><TableHeaderCell>When</TableHeaderCell><TableHeaderCell>Number</TableHeaderCell><TableHeaderCell>Person</TableHeaderCell><TableHeaderCell>Device</TableHeaderCell><TableHeaderCell>In / out</TableHeaderCell><TableHeaderCell>Counted</TableHeaderCell></TableRow></TableHeader>
                  <TableBody>
                    {scans.data.rows.length === 0 && <TableRow><TableCell colSpan={6}><Text className={s.muted}>No scans in this list.</Text></TableCell></TableRow>}
                    {scans.data.rows.map((r) => (
                      <TableRow key={r.id}>
                        <TableCell>{r.when}</TableCell><TableCell>{r.number}</TableCell><TableCell>{r.person}</TableCell><TableCell>{r.device}</TableCell><TableCell>{r.state_label}</TableCell>
                        <TableCell><Badge appearance="tint" color={r.status === 'counted' ? 'success' : r.status === 'unknown' ? 'warning' : 'subtle'}>{r.status_label}</Badge></TableCell>
                      </TableRow>))}
                  </TableBody>
                </Table>
                <Pager page={scans.data.page} per={scans.data.per} total={scans.data.total} options={[10, 25, 50, 100]} onPage={(p) => set({ page: String(p) })} onPer={(n) => set({ per: String(n), page: '' })} />
              </>
            )}
          </Panel>
        </>
      )}

      {tab === 'file' && (
        <Panel title="Bring in a file" about="From any device's own software: Excel (.xlsx) or CSV, with the person's number and the time. Look first; then bring it in. Scans already in are kept once.">
          {!data.can_manage ? <Text className={s.muted}>HR brings in files of scans.</Text> : (
            <div style={{ display: 'grid', gap: 12, maxWidth: 640 }}>
              <Choose label="Branch the device is at" required options={data.branches} value={branch} onChange={setBranch} />
              <div><Text block weight="semibold" style={{ marginBottom: 4 }}>File</Text>
                <input type="file" accept=".xlsx,.csv,.txt" aria-label="File of scans" onChange={(e) => { setFile(e.target.files?.[0] ?? null); setLook(null); setFileError('') }} /></div>
              {headings.length > 0 && (
                <div className={f.grid}>{COLUMNS.map(([k, l]) => (
                  <Choose key={k} label={l} options={headings.map((h) => ({ id: h, label: h }))} value={columns[k] ?? ''} onChange={(v) => setColumns({ ...columns, [k]: v })} />))}
                </div>
              )}
              {fileError && <MessageBar intent="error"><MessageBarBody>{fileError}</MessageBarBody></MessageBar>}
              <div className={s.actions}>
                <Button disabled={!file || !branch || busy} onClick={() => readFile(true)}>{busy && !look ? 'Reading…' : 'Look at the file'}</Button>
                <Button appearance="primary" disabled={!look || busy} onClick={() => readFile(false)}>{look ? `Bring in ${look.good} scans` : 'Bring them in'}</Button>
              </div>
              {look && (
                <div>
                  <Text block>{look.good} of {look.total} lines read{look.bad_count ? `; ${look.bad_count} could not be read` : ''}{look.unknown ? `; ${look.unknown} ${look.unknown === 1 ? 'number' : 'numbers'} nobody has yet (they wait in Scans)` : ''}.</Text>
                  <Table size="small" aria-label="First lines" style={{ marginTop: 8 }}>
                    <TableHeader><TableRow><TableHeaderCell>Number</TableHeaderCell><TableHeaderCell>Person</TableHeaderCell><TableHeaderCell>When</TableHeaderCell><TableHeaderCell>In / out</TableHeaderCell></TableRow></TableHeader>
                    <TableBody>{look.sample.map((r, i) => <TableRow key={i}><TableCell>{r.number}</TableCell><TableCell>{r.person || <Text className={s.muted}>Nobody yet</Text>}</TableCell><TableCell>{r.when}</TableCell><TableCell>{r.state}</TableCell></TableRow>)}</TableBody>
                  </Table>
                  {look.bad.slice(0, 5).map((b) => <Text key={b.line} block size={200} className={s.muted}>Line {b.line}: {b.reason}</Text>)}
                </div>
              )}
            </div>
          )}
        </Panel>
      )}

      {device && (
        <Ask title={device.id ? `Change ${device.name}` : 'Add a device'} go="Save" width={640} onClose={() => setDevice(null)}
          ready={device.name.trim() !== '' && device.branch_id !== '' && (device.brand !== 'zkteco' || device.serial_no.trim() !== '') && (device.connection === 'push' || device.brand === 'anviz' || device.host.trim() !== '')
            && (!ASKED.includes(device.brand) || !!device.id || (device.username.trim() !== '' && device.password !== ''))}
          run={() => api.saveClockDevice(device.id, { ...device, port: device.port || null }).then(finish)}>
          <div className={f.grid}>
            <TextField label="Name" required value={device.name} onChange={(v) => setDevice({ ...device, name: v })} placeholder="Front door, Kejetia" />
            <Choose label="Branch" required options={data.branches} value={device.branch_id} onChange={(v) => setDevice({ ...device, branch_id: v })} />
            <Choose label="Brand" required disabled={!!device.id} options={device.id ? data.all_brands : data.brands} value={device.brand}
              onChange={(v) => setDevice({ ...device, brand: v, connection: v === 'zkteco' ? 'push' : ASKED.includes(v) ? 'fetch' : device.connection, kind_from: v === 'anviz' ? 'order' : device.kind_from })} />
            {device.brand === 'hikvision' && <Choose label="How scans arrive" required options={data.connections} value={device.connection} onChange={(v) => setDevice({ ...device, connection: v })} />}
            {device.brand === 'zkteco' && <TextField label="Serial number" required hint="On the label, or Menu → System Info → Device Info." value={device.serial_no} onChange={(v) => setDevice({ ...device, serial_no: v })} />}
            {device.connection !== 'push' && device.brand === 'hikvision' && <>
              <TextField label="Device address in the building" required value={device.host} onChange={(v) => setDevice({ ...device, host: v })} placeholder="192.168.1.64" />
              <TextField label="Port" hint="Empty for the usual (80)." value={device.port} onChange={(v) => setDevice({ ...device, port: v.replace(/\D/g, '') })} />
              <TextField label="Device user" value={device.username} onChange={(v) => setDevice({ ...device, username: v })} placeholder="admin" />
              <TextField label="Device password" type="password" autoComplete="new-password" hint={device.has_password ? 'Kept. Type a new one only to change it.' : 'Kept encrypted; never shown again.'}
                value={device.password} onChange={(v) => setDevice({ ...device, password: v })} />
            </>}
            {device.brand === 'suprema' && <>
              <TextField label="BioStar 2 server address" required hint="In the building, as staff open BioStar 2 in a browser." value={device.host} onChange={(v) => setDevice({ ...device, host: v })} placeholder="192.168.1.20" />
              <TextField label="Port" hint="Empty for the usual (443)." value={device.port} onChange={(v) => setDevice({ ...device, port: v.replace(/\D/g, '') })} />
              <TextField label="BioStar 2 user" required={!device.id} value={device.username} onChange={(v) => setDevice({ ...device, username: v })} placeholder="zionex" />
              <TextField label="BioStar 2 password" required={!device.id} type="password" autoComplete="new-password" hint={device.has_password ? 'Kept. Type a new one only to change it.' : 'Kept encrypted; never shown again.'}
                value={device.password} onChange={(v) => setDevice({ ...device, password: v })} />
            </>}
            {device.brand === 'anviz' && <>
              <TextField label="API key" required={!device.id} hint="CrossChex Cloud → Developer mode (Anviz switches it on for the account)." value={device.username} onChange={(v) => setDevice({ ...device, username: v })} />
              <TextField label="API secret" required={!device.id} type="password" autoComplete="new-password" hint={device.has_password ? 'Kept. Type a new one only to change it.' : 'Kept encrypted; never shown again.'}
                value={device.password} onChange={(v) => setDevice({ ...device, password: v })} />
              <TextField label="CrossChex Cloud API address (optional)" hint="Empty: api.ap.crosschexcloud.com. Another region only if Anviz gives you one." value={device.host} onChange={(v) => setDevice({ ...device, host: v })} />
            </>}
            <Choose label="In or out" required options={data.kind_from} value={device.kind_from} onChange={(v) => setDevice({ ...device, kind_from: v })} />
            <TextField label="Only from this internet address (optional)" hint="The branch's fixed address, if it has one: scans from anywhere else are refused." value={device.allowed_ip} onChange={(v) => setDevice({ ...device, allowed_ip: v })} />
            <TextField label="Device time zone (optional)" hint={`Empty: the company's (${data.zone}).`} value={device.time_zone} onChange={(v) => setDevice({ ...device, time_zone: v })} placeholder="Africa/Accra" />
            {device.id && <Toggle label="Switched on" value={device.is_active} onChange={(v) => setDevice({ ...device, is_active: v })} />}
          </div>
        </Ask>
      )}

      {setup && setup.setup && (
        <Ask title={`What to type into ${setup.name}`} go="Done" ready onClose={() => setSetup(null)} run={async () => setSetup(null)} width={640}>
          <ol style={{ margin: '0 0 12px', paddingLeft: 20 }}>{setup.setup.steps.map((x) => <li key={x} style={{ marginBottom: 6 }}><Text>{x}</Text></li>)}</ol>
          {setup.setup.fields.map((x) => (
            <div key={x.label} style={{ display: 'flex', gap: 8, alignItems: 'center', marginBottom: 6, flexWrap: 'wrap' }}>
              <Text size={200} className={s.muted} style={{ minWidth: 110 }}>{x.label}</Text>
              <code style={{ wordBreak: 'break-all', flex: '1 1 260px' }}>{x.value}</code>
              <Button size="small" icon={<CopyRegular />} aria-label={`Copy ${x.label}`} onClick={() => void navigator.clipboard?.writeText(x.value)} />
            </div>))}
        </Ask>
      )}

      {link && (
        <Ask title={`Give number ${link.number} to an employee`} go="Give the number" ready={link.employee !== ''} onClose={() => setLink(null)} run={() => api.linkClockNumber(link.employee, link.number).then(finish)}>
          {link.name && <Text block className={s.muted} style={{ marginBottom: 8 }}>The device calls this person “{link.name}”.</Text>}
          <Choose label="Employee" required options={data.employees} value={link.employee} onChange={(v) => setLink({ ...link, employee: v })} />
        </Ask>
      )}

      {archiving && (
        <Ask title={`Archive ${archiving.name}`} go="Archive" ready={why.trim().length >= 3} onClose={() => setArchiving(null)} run={() => api.clockDeviceAction(archiving.id, 'archive', why).then(finish)}>
          <Text block style={{ marginBottom: 8 }}>The device stops being heard here; its scans stay.</Text>
          <TextField label="Why" required value={why} onChange={setWhy} />
        </Ask>
      )}
    </div>
  )
}
