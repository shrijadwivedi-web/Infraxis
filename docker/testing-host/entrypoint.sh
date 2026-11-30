#!/bin/sh
set -eu

# A bind-mounted file retains host ownership. Install a container-owned copy for sshd.
install -d -o root -g root -m 0700 /root/.ssh
install -o root -g root -m 0600 /run/testing-host/authorized_keys /root/.ssh/authorized_keys

exec "$@"
