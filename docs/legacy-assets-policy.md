# Production asset retirement

The standard gallery is PhotoSwipe 5.4.4. The product controller and gallery script ignore previously stored gallery-engine choices. Existing stores are upgraded by overlay; no deletion of customer files or old installed vendor assets is performed.

The production packager excludes Flot, jQVMap, Swiper 3, Magnific Popup, Moment and Bootstrap DateTimePicker compatibility directories. A repository reference audit is a hard gate: references to a retired package must be migrated before a production ZIP can be created. The source bundles can remain in Git history while they are no longer distributed. Bootstrap 3, jQuery Migrate and CodeMirror 5 are explicitly not part of these exclusions. CodeCart DateTimePicker 1.9.0 replaces the old desktop and mobile calendar; Moment and Bootstrap DateTimePicker directories are now excluded by the packaging gate. Do not assume arbitrary third-party templates or modules are compatible without testing.
