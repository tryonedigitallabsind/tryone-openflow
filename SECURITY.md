# Security

Report problems privately to businessdevelopmentofficer@tryonedigitallabsind.com. Please do not open a public issue.

## What is in place

- Outbound requests: http/https only; private, loopback, link-local, reserved and metadata addresses blocked; the connection is pinned to the checked address; every redirect is checked again and credentials are not carried to another host.
- No shell or PHP execution from workflows. Placeholders are plain lookups.
- Credentials and webhook secrets encrypted with `APP_KEY`; never returned by the API or written to exports.
- CSRF protection, rate limits, role checks, workspace isolation, audit log, Content-Security-Policy.

## Limits

- A secret typed straight into a URL, header or body field is stored as ordinary text. Use Credentials.
- Run history keeps step input and output, which may hold personal data. It is removed after `OPENFLOW_RETENTION_DAYS`.
- Redaction matches known credential values and common field names; it cannot recognise every secret.
- Hosts in `OPENFLOW_ALLOWED_PRIVATE_HOSTS` skip the address checks for every workflow on the server.
- No two-factor login and no independent security audit.
