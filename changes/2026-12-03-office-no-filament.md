### Removed
- **The classic back office's software is gone** (removing the classic back office, part 6 of 6): the server no longer installs Filament or Livewire, and 20 fewer packages are downloaded with each install and update. Nothing changes for staff: the back office at `/office` has done all the work since release 1.
- Installing and updating no longer run `php artisan filament:optimize`. Anyone updating by hand from an older copy of the guide leaves that line out (Chapter 12 says so).
