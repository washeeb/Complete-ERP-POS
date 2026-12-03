## Ubuntu installer empties its release folder first (branch `ubuntu-clean-release-extract`)
- `installer/ubuntu/install.sh` runs `rm -rf /tmp/${SLUG}-release` before `unzip -oq`. Before, files from earlier releases stayed in that folder and `rsync --delete` copied them into the server, because they were in the source. The Windows installer already emptied its `release-extract` folder first.
- Found when release BG1RIQGG0 (classic back office removed) failed at `php artisan optimize` (views) on a client server: the old `resources/views/filament/*` views came back.
- Chapter 13 has the recovery: empty the folder, then run the same install command again.
