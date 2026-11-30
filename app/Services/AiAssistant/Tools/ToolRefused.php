<?php

namespace App\Services\AiAssistant\Tools;

use RuntimeException;

/** A tool that cannot do what was asked; the message goes back to the model as the tool's error. */
class ToolRefused extends RuntimeException {}
