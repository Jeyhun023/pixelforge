#!/usr/bin/env bash
#
# Deploy origin/master to Hostinger shared hosting.
#
# The server holds a git checkout of this repository. The frontend is built
# locally (shared hosting has no Node) and copied up. Connection details come
# from the environment or a git-ignored .deploy.env:
#
#   DEPLOY_HOST, DEPLOY_PORT, DEPLOY_USER
#   DEPLOY_PATH      app directory on the server, e.g. domains/<domain>/pixelforge
#   DEPLOY_KEY       SSH key (default: ~/.ssh/hostinger_pixelforge)
#   DEPLOY_PHP       PHP 8.4 CLI binary on the server (default: php)
#   DEPLOY_COMPOSER  Composer command on the server (default: composer)
#
set -euo pipefail
cd "$(dirname "$0")/.."

# shellcheck disable=SC1091
[ -f .deploy.env ] && . ./.deploy.env
: "${DEPLOY_HOST:?Set DEPLOY_HOST}" "${DEPLOY_PORT:?Set DEPLOY_PORT}" "${DEPLOY_USER:?Set DEPLOY_USER}" "${DEPLOY_PATH:?Set DEPLOY_PATH}"
KEY="${DEPLOY_KEY:-$HOME/.ssh/hostinger_pixelforge}"
PHP="${DEPLOY_PHP:-php}"
COMPOSER="${DEPLOY_COMPOSER:-composer}"
REMOTE="$DEPLOY_USER@$DEPLOY_HOST"
SSH_CMD="ssh -p $DEPLOY_PORT -i $KEY"

remote() { $SSH_CMD "$REMOTE" "cd $DEPLOY_PATH && $1"; }

# Deploy exactly what's on GitHub, so the server always matches a real commit.
git fetch -q origin master
if [ "$(git rev-parse HEAD)" != "$(git rev-parse origin/master)" ]; then
    echo "HEAD is not origin/master. Push your changes (or check out master) first." >&2
    exit 1
fi
COMMIT="$(git rev-parse --short HEAD)"

echo "→ Building the frontend for $COMMIT"
npm run build

echo "→ Updating the code on the server"
remote "git fetch -q origin master && git reset -q --hard origin/master"

echo "→ Uploading the built assets"
rsync -az --delete -e "$SSH_CMD" public/build/ "$REMOTE:$DEPLOY_PATH/public/build/"

echo "→ Installing dependencies, migrating and caching"
remote "$COMPOSER install --no-dev --optimize-autoloader --no-interaction --quiet \
    && $PHP artisan migrate --force \
    && $PHP artisan optimize \
    && $PHP artisan queue:restart"

echo "✓ Deployed $COMMIT"
