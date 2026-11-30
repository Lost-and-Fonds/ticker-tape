# Security policy

## Supported versions

Security fixes are intended for the latest published release. This is a small pre-1.0 library; older release lines are not separately maintained.

Use a security-patched PHP and libxml runtime. The minimum libxml version declared by Composer is not a guarantee that a particular operating-system package includes all relevant security fixes.

## Reporting a vulnerability

Please report suspected vulnerabilities privately using [GitHub private vulnerability reporting](https://github.com/Lost-and-Fonds/ticker-tape/security/advisories/new) when available. If private reporting is unavailable, contact the repository maintainers privately to arrange disclosure; do not post exploit details, credentials, or private feed contents in a public issue.

Include the affected Ticker Tape, PHP and libxml versions, a minimal synthetic reproduction if possible, expected and actual behavior, and the potential impact. Remove personal information and secrets from reproductions.

## Security boundaries

Ticker Tape parses caller-supplied XML. It rejects DTDs and external entities and applies input and parser resource limits. It does not fetch feed or enclosure URLs, execute publisher-supplied code, or sanitize HTML for display.

Applications must treat returned source strings, HTML and URIs as untrusted; enforce their own rendering, transport, authorization and resource policies. Preserve original input bytes separately when exact archival fidelity is required.
