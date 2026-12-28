<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Signed commands from outside, as JSON by POST. See README.md.
 *
 * @package    local_nit_crm
 * @copyright  2026 NIT
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('NO_MOODLE_COOKIES', true);
define('NO_DEBUG_DISPLAY', true);

// phpcs:ignore moodle.Files.RequireLogin.Missing -- Another system calls this; the signature is checked instead.
require(__DIR__ . '/../../config.php');

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    // One byte more than allowed is enough to refuse a body that is too long.
    [$status, $answer] = \local_nit_crm\inbound::handle(
        (string) file_get_contents('php://input', false, null, 0, \local_nit_crm\inbound::MAXBODY + 1),
        $_SERVER['HTTP_X_NIT_TIMESTAMP'] ?? '',
        $_SERVER['HTTP_X_NIT_SIGNATURE'] ?? ''
    );
} else {
    [$status, $answer] = [405, ['error' => 'POST only']];
    header('Allow: POST');
}
http_response_code($status);
header('Content-Type: application/json');
header('Cache-Control: no-store');
echo json_encode($answer);
