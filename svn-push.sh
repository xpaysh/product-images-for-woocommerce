#!/usr/bin/env bash
#
# svn-push.sh — publish agentic-commerce-product-images to the WordPress.org plugin SVN.
#
# WP.org SVN is a RELEASE system, not git: only commit ready-to-ship code.
# Layout published:
#   trunk/        <- current plugin code (the install zip)
#   tags/<VER>/   <- immutable snapshot of this release (what installers actually pull)
#   assets/       <- wp.org LISTING images (screenshots/banner/icon) — NOT bundled in installs
#
# Trunk/tag source of truth = this plugin working tree.
#
# Screenshots are NOT part of this first commit (assets can be added later with no
# version bump / no re-review). Drop screenshot-1..5.png into ${SHOTS} and re-run
# with PUSH_ASSETS=1 when they exist.
#
# Usage:
#   ./svn-push.sh                    # interactive: SVN prompts for the password, caches it
#   SVN_PASSWORD=xxx ./svn-push.sh   # non-interactive
#   PUSH_ASSETS=1 ./svn-push.sh      # also stage assets/screenshot-*.png from ${SHOTS}
#
# SVN username = your WordPress.org username (case-sensitive). SVN password is SEPARATE
# from your wp.org login — set/get it at:
#   https://profiles.wordpress.org/me/profile/edit/group/3/?screen=svn-password
set -euo pipefail

SLUG="agentic-commerce-product-images"
SVN_URL="https://plugins.svn.wordpress.org/${SLUG}"
SVN_USER="${SVN_USER:-xpaysh}"
VER="1.0.0"

SRC="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"   # this plugin dir = trunk source
SHOTS="${HOME}/Downloads/${SLUG}-svn-assets"          # real 1920x1080 screenshots (optional)
WC="${HOME}/Downloads/${SLUG}-svn"                    # local svn working copy

AUTH=(--username "${SVN_USER}")                       # let svn prompt + cache interactively
if [[ -n "${SVN_PASSWORD:-}" ]]; then
  AUTH+=(--password "${SVN_PASSWORD}" --non-interactive)
fi

echo "==> Verifying repo is provisioned..."
if ! svn info "${SVN_URL}" >/dev/null 2>&1; then
  echo "ERROR: ${SVN_URL} does not exist yet." >&2
  echo "WP.org grants commit access within ~1h of approval. Re-run later." >&2
  exit 1
fi

echo "==> Checking out working copy to ${WC}"
if [[ -d "${WC}/.svn" ]]; then
  svn update "${WC}"
else
  svn checkout "${SVN_URL}" "${WC}"
fi
cd "${WC}"

mkdir -p trunk "tags"

echo "==> Syncing plugin code into trunk/ (honors .distignore)"
rsync -a --delete \
  --exclude '.svn' --exclude '.git' --exclude '.github' --exclude '.wordpress-org' \
  --exclude 'node_modules' --exclude 'tests' --exclude 'vendor' \
  --exclude '.idea' --exclude '.vscode' \
  --exclude '.gitignore' --exclude '.gitattributes' --exclude '.distignore' \
  --exclude '.editorconfig' --exclude '.eslintrc' \
  --exclude '.phpcs.xml*' --exclude 'phpcs.xml*' --exclude 'phpunit.xml*' \
  --exclude 'composer.*' --exclude 'package.json' --exclude 'package-lock.json' --exclude 'yarn.lock' \
  --exclude 'README.md' --exclude 'CHANGELOG.md' --exclude 'CONTRIBUTING.md' \
  --exclude 'svn-push.sh' --exclude '.DS_Store' \
  --exclude 'assets' --exclude 'models' \
  "${SRC}/" trunk/

if [[ "${PUSH_ASSETS:-0}" == "1" ]]; then
  echo "==> Staging listing assets (banner/icon/screenshots) into assets/"
  mkdir -p assets
  rsync -a --include='banner-*.png' --include='icon-*.png' --include='screenshot-*.png' \
    --exclude='*' "${SHOTS}/" assets/
  svn propset svn:mime-type image/png assets/*.png >/dev/null 2>&1 || true
fi

echo "==> svn add (new files only)"
svn add --force trunk tags >/dev/null 2>&1 || true
[[ "${PUSH_ASSETS:-0}" == "1" ]] && svn add --force assets >/dev/null 2>&1 || true

echo "==> Committing pending changes (trunk + assets)"
MSG="Release ${VER}: AI product-image editing + AI-shopper-aware delivery for WooCommerce"
[[ "${PUSH_ASSETS:-0}" == "1" ]] && MSG="Add listing assets (banner, icon, screenshots)"
svn commit "${AUTH[@]}" -m "${MSG}"

if svn info "${SVN_URL}/tags/${VER}" >/dev/null 2>&1; then
  echo "==> Tag ${VER} already exists — skipping tag step."
else
  echo "==> Tagging ${VER}"
  svn update
  svn copy trunk "tags/${VER}"
  svn commit "${AUTH[@]}" -m "Tag ${VER}"
fi

echo "==> DONE. Listing goes public at https://wordpress.org/plugins/${SLUG}/ (may take a few minutes)."
