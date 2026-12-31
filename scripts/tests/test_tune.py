"""The numbers of mario-tune: python3 -m unittest discover -s scripts/tests"""
import importlib.machinery
import importlib.util
import pathlib
import unittest

path = str(pathlib.Path(__file__).resolve().parents[1] / 'mario-tune')
loader = importlib.machinery.SourceFileLoader('mario_tune', path)
tune = importlib.util.module_from_spec(importlib.util.spec_from_loader('mario_tune', loader))
loader.exec_module(tune)
MB, GB = tune.MB, tune.GB


def server(ram, cpus=2, disk='ssd', free=40 * GB, **more):
    return {'ram': int(ram * GB), 'cpus': cpus, 'disk': disk, 'disk_free': free, 'disk_total': 2 * free, 'available': int(ram * GB / 2), 'container': False, **more}


class Plan(unittest.TestCase):
    def test_what_is_promised_always_fits_in_memory(self):
        for ram in (0.5, 1, 2, 4, 8, 16, 32, 64, 128, 512):
            with self.subTest(ram=ram):
                chosen = tune.plan(server(ram))
                sessions = chosen['max_connections'] * (512 * 1024 + 0.2 * (chosen['sort_buffer_size'] + chosen['join_buffer_size']))
                fixed = chosen['innodb_buffer_pool_size'] + chosen['aria_pagecache_buffer_size'] + chosen['innodb_log_buffer_size'] + chosen['key_buffer_size']
                self.assertLess(fixed + sessions, ram * GB * 0.92)
                self.assertGreaterEqual(chosen['innodb_buffer_pool_size'], ram * GB * 0.12)
                self.assertLessEqual(chosen['innodb_buffer_pool_size'], chosen['innodb_buffer_pool_size_max'])
                self.assertLess(chosen['innodb_buffer_pool_size_auto_min'], chosen['innodb_buffer_pool_size'])

    def test_more_server_is_never_less_mariadb(self):
        sizes = [tune.plan(server(ram)) for ram in (0.5, 1, 1.5, 2, 3, 4, 6, 8, 12, 16, 24, 32, 64)]
        for name in ('innodb_buffer_pool_size', 'max_connections', 'innodb_log_file_size', 'tmp_table_size'):
            self.assertEqual([one[name] for one in sizes], sorted(one[name] for one in sizes), name)

    def test_a_server_for_the_database_gives_it_most_of_the_memory(self):
        self.assertGreater(tune.plan(server(8))['innodb_buffer_pool_size'], 4.8 * GB)
        self.assertGreater(tune.plan(server(64))['innodb_buffer_pool_size'], 42 * GB)

    def test_the_disk_and_the_profile(self):
        self.assertEqual((1, 200), tuple(tune.plan(server(4, disk='hdd'))[name] for name in ('innodb_flush_neighbors', 'innodb_io_capacity')))
        self.assertEqual(0, tune.plan(server(4, disk='nvme'))['innodb_flush_neighbors'])
        self.assertEqual(2, tune.plan(server(4))['innodb_flush_log_at_trx_commit'])
        self.assertEqual(1, tune.plan(server(4), {'profile': 'safe'})['innodb_flush_log_at_trx_commit'])
        self.assertLessEqual(tune.plan(server(64, free=5 * GB))['innodb_log_file_size'], 256 * MB)

    def test_choices_win(self):
        chosen = tune.plan(server(8), {'memory': 30, 'connections': 700})
        self.assertEqual(700, chosen['max_connections'])
        self.assertAlmostEqual(0.3 * 8 * GB, chosen['innodb_buffer_pool_size'], delta=16 * MB)

    def test_temporary_files_go_to_the_disk_and_never_fill_it(self):
        self.assertNotIn('tmpdir', tune.plan(server(4)), 'somebody chose where')
        self.assertEqual('/var/tmp', tune.plan(server(4, tmpdir='/var/tmp'))['tmpdir'])
        room = tune.temporary_space(40 * GB)
        self.assertEqual(20 * GB, room['max_tmp_total_space_usage'])
        self.assertEqual(15 * GB, room['max_tmp_session_space_usage'])
        # The files in use come back when their query ends: the limit does not chase its own tail.
        self.assertEqual(room, tune.temporary_space(30 * GB, 10 * GB))
        self.assertEqual(256 * MB, tune.temporary_space(0)['max_tmp_total_space_usage'])

    def test_mariadb_comes_first(self):
        told = {name: dict(line.split('=', 1) for line in lines) for name, lines in tune.services(server(4), ['php8.5-fpm']).items()}
        scores = [int(told[name]['OOMScoreAdjust']) for name in ('mariadb', 'php8.5-fpm', 'supervisor')]
        self.assertEqual(scores, sorted(scores))
        self.assertGreater(int(told['mariadb']['CPUWeight']), 100)
        self.assertLess(int(told['supervisor']['CPUWeight']), 100)
        self.assertEqual('continue', told['supervisor']['OOMPolicy'], 'one worker does not take the others with it')
        self.assertNotIn('OOMScoreAdjust', ''.join(tune.services(server(4, container=True))['mariadb']))

    def test_a_file_after_the_one_of_mario_wins(self):
        settings = {'innodb_buffer_pool_size': 2 * GB, 'lock_wait_timeout': 300, 'max_connections': 200}
        mine = ['--max-connections=50', '--innodb_buffer_pool_size=2G', '--lock_wait_timeout=300', '--max_connections=200']
        self.assertEqual([], tune.others_say(settings, mine))
        self.assertEqual([], tune.others_say(settings, []))
        self.assertEqual(['innodb_buffer_pool_size', 'lock_wait_timeout'], tune.others_say(settings, [*mine, '--innodb-buffer-pool-size=1G', '--loose-lock-wait-timeout=60', '--skip-networking']))

    def test_the_file(self):
        text = tune.for_file({'innodb_buffer_pool_size': 2 * GB, 'tmp_table_size': 48 * MB, 'thread_cache_size': 128, 'query_cache_size': 0, 'max_connections': 1024})
        self.assertEqual('innodb_buffer_pool_size = 2G\ntmp_table_size = 48M\nthread_cache_size = 128\nquery_cache_size = 0\nmax_connections = 1024\n', text)


class Choices(unittest.TestCase):
    def test_what_is_understood(self):
        after = tune.choose(tune.DEFAULTS, {'profile': 'safe', 'memory': '55', 'connections': 'auto', 'swap': '4', 'auto': 'off'})
        self.assertEqual({'auto': False, 'profile': 'safe', 'memory': 55, 'connections': 'auto', 'swap': 4.0}, after)

    def test_what_is_refused(self):
        for wrong in ({'profile': 'turbo'}, {'memory': '99'}, {'connections': '-1'}, {'swap': 'lots'}, {'swap': '900'}, {'auto': 'maybe'}, {'innodb': '1'}):
            with self.subTest(wrong=wrong), self.assertRaises(ValueError):
                tune.choose(tune.DEFAULTS, wrong)


class Swap(unittest.TestCase):
    def swap(self, used, files=(2,), **more):
        return {'total': int(sum(files) * GB), 'used': int(used * GB), 'files': [int(size * GB) for size in files], 'calm_since': None, **more}

    def test_the_base(self):
        self.assertEqual(2 * GB, tune.swap_base(server(1)))
        self.assertEqual(4 * GB, tune.swap_base(server(32)))
        self.assertEqual(1 * GB, tune.swap_base(server(2, free=10 * GB)))
        self.assertEqual(0, tune.swap_base(server(2, container=True)))
        self.assertEqual(0, tune.swap_base(server(2), {'swap': 'off'}))
        self.assertEqual(6 * GB, tune.swap_base(server(2), {'swap': 6}))

    def test_it_grows_when_it_fills_up_and_the_disk_allows(self):
        self.assertIsNone(tune.swap_step(server(2), self.swap(1.0)))
        self.assertEqual('grow', tune.swap_step(server(2), self.swap(1.7)))
        self.assertIsNone(tune.swap_step(server(2, free=2 * GB), self.swap(1.7)))
        self.assertIsNone(tune.swap_step(server(2), self.swap(3.9, files=(2, 1, 1))), 'twice the memory is enough')
        self.assertIsNone(tune.swap_step(server(2), self.swap(1.7), {'swap': 2}), 'a size that was chosen stays')
        self.assertIsNone(tune.swap_step(server(2, container=True), self.swap(1.7)))

    def test_it_shrinks_after_half_an_hour_of_calm(self):
        calm = self.swap(0.2, files=(2, 1), calm_since=1000)
        self.assertTrue(tune.swap_calm(calm))
        self.assertIsNone(tune.swap_step(server(2), calm, now=1000 + 600))
        self.assertEqual('shrink', tune.swap_step(server(2), calm, now=1000 + 1800))
        self.assertIsNone(tune.swap_step(server(2), self.swap(0.2, calm_since=1000), now=9000), 'the base stays')
        self.assertFalse(tune.swap_calm(self.swap(1.5, files=(2, 1))))


if __name__ == '__main__':
    unittest.main()
