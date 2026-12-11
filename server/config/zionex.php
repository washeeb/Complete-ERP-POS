<?php

/*
 * ZionEX Platform (synclytics/zionex-platform, kept in server/packages so client servers and CI need no GitHub access).
 * The Suite uses its shared parts (counted words so far) but has its own audit trail and outbox, so the platform's
 * tables are not created here. Its other settings keep the platform's defaults.
 */
return [
    'migrations' => false,
];
