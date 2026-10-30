<?php

namespace App\Services\Gbif;

use RuntimeException;

/**
 * Любая ошибка при обращении к GBIF: тайм-аут, код ошибки HTTP, неверный формат ответа.
 * Текст исключения написан для пользователя и показывается в интерфейсе.
 */
class GbifException extends RuntimeException {}
