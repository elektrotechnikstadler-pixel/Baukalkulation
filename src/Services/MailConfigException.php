<?php
namespace App\Services;

/**
 * Bewusst formulierte Konfigurationsmeldung von `MailService` (z. B. fehlender
 * Absender) – anders als generische Versandfehler darf dieser Text unverändert
 * an den Client (E-014/M12, AP-20261119-sammel-aenderungen B2d Korrekturrunde 1):
 * er nennt keine Interna, sondern einen Handlungshinweis für den Admin-Bereich.
 */
final class MailConfigException extends \RuntimeException
{
}
