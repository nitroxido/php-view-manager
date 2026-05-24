# Security Policy

## Supported Versions

| Version | Supported          |
|---------|--------------------|
| 1.x     | :white_check_mark: |

## Reporting a Vulnerability

**Please do NOT report security vulnerabilities via public GitHub Issues.**

Instead, report through GitHub Private Vulnerability Reporting (PVR) using the repository's security contact or private security advisory flow.

Include:
- Description of the vulnerability
- Steps to reproduce
- Potential impact
- Suggested fix (if any)

We will acknowledge receipt within 48 hours and provide a security update within 14 days.

## Security Measures

### CI/CD Pipeline

This project implements hardened GitHub Actions workflows:

1. **Action Pinning**: All GitHub Actions are pinned to exact commit SHAs (not semantic versions)
   - Prevents tag spoofing and man-in-the-middle attacks
   - Dependabot automatically updates SHAs weekly with manual review

2. **Least Privilege Permissions**: Workflow permissions limited to `contents: read`
   - Prevents compromised actions from modifying code or accessing secrets
   - Each job has minimal required permissions

3. **Dependency Integrity**:
   - Composer uses `composer.lock` for reproducible installs
   - `COMPOSER_DISCARD_CHANGES=stash` prevents tampering with vendor files
   - `--no-cache` disables local cache to avoid stale artifacts

4. **Composer Hardening**:
   - Composer version pinned to 2.7.2
   - `--optimize-autoloader` enables security-relevant optimizations
   - `--no-dev` for test jobs to reduce attack surface

5. **Supply Chain Visibility**:
   - Dependabot monitors both actions and dependencies
   - Weekly security updates reviewed before merge

### PHP Best Practices

- **Strict types**: All code uses `declare(strict_types=1)`
- **Final classes**: Compiler and runtime classes are `final` to prevent extension
- **Input validation**: Template paths reject path traversal (`..`)
- **Output escaping**: Automatic HTML context escaping via `Escaper` class

### Dependencies

- PHP 8.4 with strict typing and readonly properties
- Minimal external dependencies (only `intl`, `json`, `mbstring` from PHP core)
- No dev-time dependency bloat in production packages

## Vulnerability Disclosure Timeline

- **T+0**: Vulnerability reported
- **T+48h**: Acknowledgment and severity assessment
- **T+7d**: Fix prepared and tested
- **T+14d**: Security release published + CVE requested (if applicable)
- **T+30d**: Public disclosure

## Security-Related Commits

Security fixes are marked with `[SECURITY]` prefix for easy tracking.

## Questions?

Contact the maintainers with any security concerns.
