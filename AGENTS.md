# Standards Adoption Instructions

For every ordinary engineering task:

1. Read the [standards adoption manifest](docs/php-engineering-standards/STANDARDS_MANIFEST.md).
2. Identify the affected file scope and the recorded Profile Activations that apply to it.
3. Use the locally recorded Resolved Applicable Standards Set, and read only the standards that apply to the task scope.
4. Do not resolve Adoption from upstream again for ordinary tasks; refer to the Control Set and the verified local result.
5. Follow the adoption process in the [Standards Adoption Standard](docs/php-engineering-standards/standards/STANDARDS_ADOPTION_STANDARD_AR.md) when performing Adoption, Upgrade, or Manifest Validation.

## AI Collaboration Workflow

Before planning, implementation, or review, resolve the governing context from this file, the manifest, and the applicable `ACTIVE` decisions in the [Decisions Index](docs/decisions/DECISIONS_INDEX.md). Read the core role, authority, and applicability contracts and every section that applies to the task in the [AI Collaboration Workflow Standard](docs/php-engineering-standards/standards/ai/AI_COLLABORATION_WORKFLOW_AR.md) by their full meaning, and carry the accumulated applicable set forward. A summary does not replace the source, and strict release coverage is not reduced.

Start with the pinned [context lifecycle Skill](.agents/skills/maatify-standards-context-lifecycle/SKILL.md), then use the Skills recorded in the manifest that match the role and step.

- Project-specific AI collaboration exceptions: **NONE**.
- Additional path-specific `AGENTS.md` files: **NONE** (the repository currently contains only this root file).
