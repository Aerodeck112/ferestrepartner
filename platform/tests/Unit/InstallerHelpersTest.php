<?php

namespace Tests\Unit;

use Dotenv\Dotenv;
use PHPUnit\Framework\TestCase;

/** The browser installer (public/install.php): .env quoting, SQL dump splitting and the admin password rule. */
class InstallerHelpersTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        if (! defined('FP_INSTALLER_TEST')) {
            define('FP_INSTALLER_TEST', true);
        }
        require_once dirname(__DIR__, 2).'/public/install.php';
    }

    public function test_env_values_read_back_exactly(): void
    {
        $values = ['plain' => 'fp_user', 'spaces' => 'Ferestre Partner', 'hash' => 'pa#ss word', 'dollar' => 'p$ss${APP_NAME}w"rd\\x',
            'quote' => "it's \"ok\"", 'key' => 'base64:'.base64_encode(random_bytes(32)), 'url' => 'https://ferestrepartner.ro', 'empty' => ''];
        $env = "APP_NAME=Test\n# DB_PASSWORD=old\n";
        foreach ($values as $k => $v) {
            $env = fp_env_set($env, 'V_'.strtoupper($k), $v);
        }
        $env = fp_env_set($env, 'DB_PASSWORD', 'n3w$ecret');
        $parsed = Dotenv::parse($env);
        foreach ($values as $k => $v) {
            $this->assertSame($v, $parsed['V_'.strtoupper($k)], $k);
        }
        $this->assertSame('n3w$ecret', $parsed['DB_PASSWORD']);
        $this->assertSame(1, substr_count($env, 'DB_PASSWORD='), 'a commented key is replaced, not duplicated');
    }

    public function test_env_value_with_both_apostrophe_and_dollar_is_refused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        fp_env_value("a'b\$c");
    }

    public function test_sql_dump_is_split_into_statements(): void
    {
        $dump = "/*M!999999\\- enable the sandbox mode */ \n-- MariaDB dump\n\n/*!40101 SET NAMES utf8mb4 */;\n"
            ."CREATE TABLE `t` (\n  `id` int,\n  `v` text\n);\n"
            ."INSERT INTO `t` VALUES (1,'a;\\nb'),(2,'-- not a comment;');\n";
        $lines = preg_split('/(?<=\n)/', $dump, -1, PREG_SPLIT_NO_EMPTY);
        $stmts = iterator_to_array(fp_sql_statements($lines), false);
        $this->assertSame([
            '/*!40101 SET NAMES utf8mb4 */;',
            "CREATE TABLE `t` (\n  `id` int,\n  `v` text\n);",
            "INSERT INTO `t` VALUES (1,'a;\\nb'),(2,'-- not a comment;');",
        ], $stmts);
    }

    public function test_admin_password_rule_matches_create_admin(): void
    {
        $this->assertNotNull(fp_password_problem('Scurt1a'));
        $this->assertNotNull(fp_password_problem('toatemiciconcifre1'));
        $this->assertNotNull(fp_password_problem('FaraCifreDeloc'));
        $this->assertNull(fp_password_problem('Ferestre-Partner-2026'));
    }
}
