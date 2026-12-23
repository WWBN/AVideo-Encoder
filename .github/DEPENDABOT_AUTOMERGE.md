# Dependabot auto-merge

`workflows/dependabotautomerge.yml` merges same-repository Dependabot PRs targeting
`master` after every CI check succeeds, for every update type (major included).
Failed or pending checks, conflicts and drafts block merging. The merge request
includes the tested head SHA, so a newer, untested commit cannot be merged by that run.
It runs after each CI workflow, every hour and on manual dispatch.

## Workflow-file updates

The built-in `GITHUB_TOKEN` cannot merge PRs that change `.github/workflows/`
(for example `actions/checkout` bumps). For those, create a fine-grained personal
access token selecting only `WWBN/AVideo-Encoder`, with Contents and Workflows
read and write, and Pull requests, Checks and Commit statuses read. Save it as the
Actions secret `DEPENDABOT_AUTOMERGE_TOKEN`. Never put the token in files, logs or
comments. Without it, those PRs stay open with a failed run that lists them.

Run it by hand with:

```sh
gh workflow run dependabotautomerge.yml --repo WWBN/AVideo-Encoder --ref master
```
