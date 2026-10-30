<?php

namespace App\Services;

use RuntimeException;

/**
 * Импорт нельзя выполнить по смыслу запроса (например, выбранный таксон не является видом).
 * Текст исключения написан для пользователя и сохраняется в истории импорта.
 */
class ImportRejected extends RuntimeException {}
