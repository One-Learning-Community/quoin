# Security policy

## Supported versions

Security fixes go into the latest minor version only. From 1.0, upgrading to the latest minor within a major version is safe by the [compatibility promise](https://one-learning-community.github.io/quoin/guide/compatibility.html), so fixes are not backported to older minors. Before 1.0, fixes go into the latest 0.x minor, which may itself change the API.

## What counts

[Untrusted input](https://one-learning-community.github.io/quoin/guide/untrusted-input.html) lists the inputs that are safe to fill from user content, such as rich text, equations and SVG drawn in a PDF, and the ones that must come only from the application, such as file paths, inline SVG in HTML, PDF templates and fonts. A problem caused by user content in a safe input is a vulnerability: a script or link that gets through, a file read or network request that shouldn't happen, or input that takes unbounded time or memory. Input that is large but bounded and slow is a bug; open an issue for it.

## Reporting

Report a vulnerability privately through [GitHub's private vulnerability reporting](https://github.com/One-Learning-Community/quoin/security/advisories/new), not in a public issue. Include the version, the input that causes it, and what happens.

You'll get a reply when the report has been read. A confirmed vulnerability is fixed in a patch release, and the changelog and advisory credit you unless you'd rather not be named.
