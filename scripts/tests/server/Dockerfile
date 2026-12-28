# A server for scripts/tests/install.sh: Ubuntu 26.04 with systemd, and nothing of what Mario needs.
FROM ubuntu:26.04
ENV DEBIAN_FRONTEND=noninteractive container=docker
RUN apt-get update -qq && apt-get install -y -qq --no-install-recommends systemd systemd-sysv dbus ca-certificates curl sudo git iproute2 procps kmod >/dev/null \
    && rm -f /usr/sbin/policy-rc.d
# The container is privileged, so it sees the terminals of the computer it runs on: no login on them.
RUN systemctl mask getty.target getty@.service serial-getty@.service console-getty.service
STOPSIGNAL SIGRTMIN+3
# systemd needs the unified hierarchy, also where Docker still gives the old one.
CMD ["/bin/sh", "-c", "[ -f /sys/fs/cgroup/cgroup.controllers ] || mount -t cgroup2 none /sys/fs/cgroup; exec /sbin/init"]
