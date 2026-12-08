<?php

namespace App\Services\Ai;

/** The provider answered with an error or could not be reached. Logged in ai_usage with ok = false. */
class AiFailed extends \RuntimeException {}
