# Changelog

All notable changes to this project will be documented in this file.

## [1.8.1] - 2026-12-09

- Security: adding an annotation canvas (`local_ivannotation_add`) needs `mod/interactivevideo:edit` in the activity. Before, any logged-in user could add one to any activity and set any of its fields. The activity is checked against its context, the record is built on the server, and the function is declared as a write.

## [1.7.1+] - 2026-06-08

- Refresh Khmer (km) language strings.
- Require Interactive Video 1.8.1+ (2026060800).

## [1.0] - 2024-11-05

### First release