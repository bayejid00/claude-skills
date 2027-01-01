# Git shortcuts: `git rso` and `git rlb`

Two global Git aliases for checking GitHub branches and cleaning up old local ones.

| Shortcut | Short for | What it does | Changes anything? |
|----------|-----------|--------------|-------------------|
| `git rso` | `git remote show origin` | Shows the remote URL, default branch, every remote branch, and which local branches are up to date, ahead or behind | No |
| `git rlb -n` | remove local branches, preview | Lists the local branches `git rlb` would delete | Only refreshes `origin/*` |
| `git rlb` | remove local branches | Deletes local branches that no longer exist on GitHub | Yes, local branches only |

## Setup (once per computer)

Paste both commands in a terminal (macOS, Linux, or Git Bash on Windows). They are saved in `~/.gitconfig` and work in every repo.

**1. `git rso`**

```bash
git config --global alias.rso 'remote show origin'
```

**2. `git rlb`** (copy the whole block)

```bash
git config --global alias.rlb '!f() {
  git fetch --prune origin || return 1
  cur=$(git symbolic-ref --quiet --short HEAD)
  git for-each-ref --format="%(refname:short) %(upstream)" refs/heads | while read -r b up; do
    case "$b" in "$cur"|master|main|develop) continue ;; esac
    git show-ref --verify --quiet "refs/remotes/origin/$b" && continue
    [ -n "$up" ] && git show-ref --verify --quiet "$up" && continue
    n=$(git rev-list --count "refs/heads/$b" --not --remotes=origin) || continue
    if [ "$n" -gt 0 ]; then echo "KEPT    $b ($n commit(s) not on GitHub)"
    elif [ "$1" = "-n" ]; then echo "WOULD DELETE $b"
    else git branch -D "$b"; fi
  done
}; f'
```

**3. Check**

```bash
git config --global --get-regexp '^alias\.(rso|rlb)'
```

Running the setup again replaces the old version of each alias.

## Daily use

Run these inside any repo whose remote is named `origin`:

```bash
git rso       # what is on GitHub, and what is stale here?
git rlb -n    # preview
git rlb       # delete
```

In `git rso`, a branch marked `stale` was deleted on GitHub. `git rlb` clears that stale entry and then the matching local branch.

## What `git rlb` keeps

- The branch you are on, and `master`, `main` and `develop`.
- Any branch that still exists on GitHub.
- Any branch with commits that are not on GitHub, shown as `KEPT <branch> (N commit(s) not on GitHub)`. Squash-merged branches usually land here too, because their original commits are not on GitHub. Check them, then delete by hand with `git branch -D <branch>`.

It never deletes a branch on GitHub. Uncommitted changes are not touched.

A local branch you created but never committed to is deleted too: it is not on GitHub and has nothing to lose.

## Undo

Git prints the commit when it deletes a branch: `Deleted branch my-fix (was 1a2b3c4).` Bring it back with:

```bash
git branch my-fix 1a2b3c4
```

## Remove the shortcuts

```bash
git config --global --unset alias.rso
git config --global --unset alias.rlb
```
