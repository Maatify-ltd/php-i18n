# Maatify Engineering Standards Adoption Manifest

## Adoption Record

- **Overall Resolution Status:** `VALID`
- **Adoption Model:** Selective pinned adoption
- **Upstream Repository:** `https://github.com/Maatify-ltd/php-engineering-standards.git`
- **Adoption Commit:** `88059312fe18b845e345d1b2b6d3042376e93c73`
- **Adoption Date:** `2026-11-29`
- **Latest Applicability Re-evaluation:** `2026-11-29` against the exact Adoption Commit.
- **Additional Standards:** None
- **Explicit Exceptions/Overrides:** None

## Pinned Adoption Control Set

All files below are copied from the exact Adoption Commit recorded above.

- [Standards Adoption Standard](standards/STANDARDS_ADOPTION_STANDARD_AR.md) — `std-standards-adoption` `5.0.2`
- [Composer Package Profile](standards/profiles/COMPOSER_PACKAGE_PROFILE.md) — `composer-package` `5.0.0`
- [Repository Governance Profile](standards/profiles/REPOSITORY_GOVERNANCE_PROFILE.md) — `repository-governance` `4.0.0`

## Pinned Operational Assets Set

| Kind | Upstream Path | Local Path | SHA-256 |
|---|---|---|---|
| `skill` | `.agents/skills/maatify-standards-context-lifecycle/SKILL.md` | `.agents/skills/maatify-standards-context-lifecycle/SKILL.md` | `ad2ad3fd5b1bddc1a344e7aca596aa6a72b363ada1e6036d00a2af317c9f0f97` |
| `skill` | `.agents/skills/maatify-strict-release-acceptance/SKILL.md` | `.agents/skills/maatify-strict-release-acceptance/SKILL.md` | `e1c629c99fafac300977e75cd68077d23ea4015c837eb25023d4705c33eafc42` |
| `deterministic-helper` | `.agents/helpers/maatify-governance-context.php` | `.agents/helpers/maatify-governance-context.php` | `644d935f3f4d669903334ff8f2160ae4166ec3a7f1296587c89851143f7aa831` |

## Active Profiles

### Activation 1: `composer-package`

- **Profile Version:** `5.0.0`
- **Scope:** `/`
- **Resolution Status:** `VALID`
- **Exception State:** `NONE`
- **Activation:** [Composer Package Profile](standards/profiles/COMPOSER_PACKAGE_PROFILE.md)

### Activation 2: `repository-governance`

- **Profile Version:** `4.0.0`
- **Scope:** `/`
- **Resolution Status:** `VALID`
- **Exception State:** `NONE`
- **Activation:** [Repository Governance Profile](standards/profiles/REPOSITORY_GOVERNANCE_PROFILE.md)

## Resolved Applicable Standards Set

These are the final Stage 2 applicable standards for the two activations at `/`, for this standalone PDO/MySQL Composer package. Candidate standards excluded by their canonical applicability are not listed here.

| Standard ID | Version | Local path | Resolution provenance |
|---|---:|---|---|
| `std-package-building` | 7.0.0 | [PACKAGE_BUILDING_STANDARD.md](standards/packages/PACKAGE_BUILDING_STANDARD.md) | Direct requirement of `composer-package` at `/`; standalone Composer package |
| `std-composer-package` | 8.0.0 | [COMPOSER_PACKAGE_STANDARD.md](standards/packages/COMPOSER_PACKAGE_STANDARD.md) | Direct requirement of `composer-package` at `/`; repository is the standalone package root |
| `std-ci-workflow` | 8.0.0 | [CI_WORKFLOW_STANDARD.md](standards/packages/CI_WORKFLOW_STANDARD.md) | Direct requirement of `composer-package` at `/`; package CI scope |
| `std-library-presentation` | 7.0.0 | [LIBRARY_PRESENTATION_STANDARD.md](standards/packages/LIBRARY_PRESENTATION_STANDARD.md) | Direct requirement of `composer-package` at `/`; standalone reusable package presentation scope |
| `std-testing` | 4.0.0 | [TESTING_STANDARD.md](standards/testing/TESTING_STANDARD.md) | Direct requirement of `composer-package` at `/`; package testing scope |
| `std-php-source-documentation` | 1.0.0 | [PHP_SOURCE_DOCUMENTATION_STANDARD.md](standards/php/PHP_SOURCE_DOCUMENTATION_STANDARD.md) | Direct requirement of `composer-package` at `/`; the package owns manually maintained PHP source |
| `std-php-coding-style` | 1.0.3 | [PHP_CODING_STYLE_STANDARD.md](standards/php/PHP_CODING_STYLE_STANDARD.md) | Direct requirement of `composer-package` at `/`; the package owns manually maintained PHP code |
| `std-documentation-lifecycle` | 3.1.1 | [DOCUMENTATION_LIFECYCLE_STANDARD_AR.md](standards/governance/DOCUMENTATION_LIFECYCLE_STANDARD_AR.md) | Direct requirement of both active profiles; package owns durable documentation and repository governance records |
| `std-decision-governance` | 1.0.0 | [DECISION_GOVERNANCE_STANDARD_AR.md](standards/governance/DECISION_GOVERNANCE_STANDARD_AR.md) | Direct requirement of `repository-governance` at `/`; Maatify repository governance applies |
| `std-ai-collaboration-workflow` | 13.0.0 | [AI_COLLABORATION_WORKFLOW_AR.md](standards/ai/AI_COLLABORATION_WORKFLOW_AR.md) | Direct requirement of `repository-governance` at `/` |
| `std-github-phase-stack-workflow` | 5.0.0 | [GITHUB_PHASE_STACK_WORKFLOW_AR.md](standards/GITHUB_PHASE_STACK_WORKFLOW_AR.md) | Direct requirement of `repository-governance` at `/` |
| `std-public-contract-evolution` | 1.0.0 | [PUBLIC_CONTRACT_EVOLUTION_STANDARD_AR.md](standards/contracts/PUBLIC_CONTRACT_EVOLUTION_STANDARD_AR.md) | Direct requirement of both active profiles; I18n has a published consumer contract in the v1.0.0-rc.2 distribution |

## Resolution Summary

Both profiles apply at the standalone package root and neither extends another profile. The 13 unique candidates resolve to the 12 listed standards. Public Contract Evolution applies to the published I18n consumer contract. External Provider Verification is excluded because the package owns no provider-specific contract. The package owns PDO/MySQL repositories, schema, manually maintained PHP, tests and governance documentation, so the applicable persistence and verification clauses apply.

This upgrade replaces pin `1f560795397f24bddcc3d09b982ff93a77f7154e` with the exact approved upstream snapshot recorded above. No explicit additional standards or exceptions apply.
