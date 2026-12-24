<?php

/*
 * Clock-in devices (paid add-on "clock_devices"). A file of scans from any brand works as soon as the add-on is on the
 * licence. Each brand's live connection stays off until it has been proven on a real device: list the brands to switch
 * on, for a site testing one (CLOCK_DEVICE_BRANDS=hikvision,zkteco). The sales demo shows both (it never talks to a device).
 */
return [
    'brands' => array_values(array_filter(array_map('trim', explode(',', (string) env('CLOCK_DEVICE_BRANDS', env('ERP_DEMO') ? 'hikvision,zkteco' : ''))))),
];
