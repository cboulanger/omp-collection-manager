<?php

/**
 * @file classes/EditorApprovalRequiredException.php
 *
 * Copyright (c) 2024-2026 Christian Boulanger
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class EditorApprovalRequiredException
 * @ingroup plugins_generic_ompCollectionManager
 * @brief Thrown when code tries to email a chapter author without an explicit
 *        editor action. Automatic reminders are the only allowed exception.
 */

namespace APP\plugins\generic\ompCollectionManager\classes;

use RuntimeException;

class EditorApprovalRequiredException extends RuntimeException
{
}
