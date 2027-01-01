<?php

declare(strict_types=1);

namespace DarkMode\Joomla\Field;

use DarkMode\ContrastView;
use DarkMode\Guard;
use DarkMode\InvalidSheet;
use DarkMode\Joomla\Admin;
use DarkMode\Joomla\JoomlaPlatform;
use DarkMode\Scheme;
use DarkMode\State;
use DarkMode\Texts;
use DarkMode\Typed;
use Joomla\CMS\Form\FormField;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Uri\Uri;

/**
 * Plugin options field: one row per YOOtheme template style with its capture status and
 * Capture / Remove buttons. The buttons submit the options form (which carries Joomla's CSRF
 * token) to com_ajax via `formaction`; the plugin's onAjaxDarkmode handles them.
 */
final class StylesField extends FormField
{
    private const FAILED = 'The template styles could not be shown. The PHP error log has the reason; installing the plugin again usually repairs it.';

    /** @var string */
    protected $type = 'Styles';

    protected function getInput(): string
    {
        return Guard::run('options field', $this->table(...)) ?? '<div class="alert alert-danger">'
            . self::e(Guard::run('options field text', static fn(): string => new Texts(new JoomlaPlatform()->locale())->get(self::FAILED)) ?? self::FAILED) . '</div>';
    }

    private function table(): string
    {
        $platform = new JoomlaPlatform();
        $texts = new Texts($platform->locale());
        // Escaped, for the page.
        $t = static fn(string $english, string|int ...$values): string => self::e($texts->get($english, ...$values));
        $store = $platform->store();
        $action = self::e(Uri::base() . 'index.php?option=com_ajax&plugin=darkmode&group=system&format=raw');
        $styles = Admin::styles();

        if (!$styles) {
            return '<div class="alert alert-info">' . $t('No YOOtheme Pro template style found.') . '</div>';
        }

        $bold = static fn(string $english): string => '<strong>' . $t($english) . '</strong>';
        $html = '<p>' . sprintf($t('Quickest way: in the YOOtheme customizer of a template style, pick the alternate style (for example a dark style) in Style, then open %s and click Capture. Nothing is saved as your site style.'), $bold('Settings > Dark Mode')) . '</p>'
            . '<p>' . sprintf($t('Or from here: open the customizer, pick or design the alternate style and save it. Then click %s here, and switch the customizer back to your main style and save it.'), $bold('Capture current style')) . '</p>'
            . '<div class="table-responsive"><table class="table align-middle" data-darkmode-styles><thead><tr><th scope="col">' . $t('Template style') . '</th><th scope="col">' . $t('Alternate scheme') . '</th><th scope="col">' . $t('Main style is') . '</th><th scope="col"></th></tr></thead><tbody>';

        // Once per site: the hint to generate again, until an administrator dismisses it.
        $dismissed = $platform->dismissedGeneration();

        // Contrast check, on demand (&darkmode_contrast=<style id>): a read-only report under the table.
        $contrastId = Typed::int(Uri::getInstance()->getVar('darkmode_contrast'));
        $contrast = '';

        foreach ($styles as $id => $title) {
            $state = $platform->state($id);
            $baseHash = $store->currentBaseHash($id);
            // First view after the switch-back: remember which main style the capture belongs to.
            if ($state && $baseHash !== null && ($paired = $state->pairWith($baseHash))) {
                $platform->saveState($state = $paired);
            }
            $captured = $state && $store->has($state);

            $status = $t('No alternate scheme captured.');
            if ($captured) {
                $alt = $texts->get($state->alt()->value);
                $date = self::date($state->capturedAt);
                $status = self::e(ucfirst(match (true) {
                    $state->isGenerated() => $texts->get('%s scheme generated automatically on %s.', $alt, $date),
                    $state->style !== '' => $texts->get('%s scheme captured from %s on %s.', $alt, $state->style, $date),
                    default => $texts->get('%s scheme captured on %s.', $alt, $date),
                }));
            }
            $warning = static fn(string $english): string => '<br><span class="text-warning">' . $t($english) . '</span>';
            if ($captured && $baseHash !== null && $state->isSameAsBase($baseHash)) {
                $status .= $warning('The main style is still the captured one: switch the customizer back and save.');
            } elseif ($captured && $baseHash !== null && $state->isStale($baseHash) && $state->isGenerated()) {
                $status .= $warning('The main style was saved again after the scheme was generated: click "Generate again" so it follows the new colours.');
            } elseif ($captured && $baseHash !== null && $state->isStale($baseHash)) {
                $status .= $warning($state->lightweight
                    ? 'The main style was saved again after the lightweight sheet was built: click "Rebuild lightweight". Re-capture if shared fonts or spacing changed.'
                    : 'The main style was saved again after the capture; re-capture if shared fonts or spacing changed.');
            }
            if ($captured && $state->wantsNewGeneration($dismissed)) {
                $status .= sprintf(
                    '<br><span class="text-warning" data-darkmode-hint>%s</span> <button type="submit" class="btn btn-link btn-sm p-0 align-baseline" formaction="%s" formmethod="post" formnovalidate name="darkmode_action" value="dismiss:%d" data-darkmode-dismiss>%s</button>',
                    $t('A generated scheme now keeps see-through text, such as meta and muted text, as readable as in your main style. Click "Generate again" to update yours; its colours will change a little.'),
                    $action,
                    $id,
                    $t('Dismiss'),
                );
            }
            if ($captured && $store->usesDiff($state)) {
                $status .= '<br>' . $t('Lightweight mode: on (%s KB before compression).', number_format((int) filesize($store->diffPath($id)) / 1024, 1));
            } elseif ($captured && $state->lightweight) {
                $status .= $warning('The lightweight sheet is missing on disk: the full sheet is served. Rebuild it.');
            }

            $options = '';
            foreach (Scheme::cases() as $scheme) {
                $options .= sprintf(
                    '<option value="%s"%s>%s</option>',
                    $scheme->value,
                    ($state->base ?? Scheme::Light) === $scheme ? ' selected' : '',
                    $t($scheme === Scheme::Light ? 'light (captured = dark mode)' : 'dark (captured = light mode)'),
                );
            }

            $buttons = sprintf(
                '<button type="submit" class="btn btn-primary btn-sm" formaction="%s" formmethod="post" formnovalidate name="darkmode_action" value="capture:%d">%s</button>',
                $action,
                $id,
                $t('Capture current style'),
            );
            $buttons .= sprintf(
                ' <button type="submit" class="btn btn-secondary btn-sm" formaction="%s" formmethod="post" formnovalidate name="darkmode_action" value="generate:%d" title="%s">%s</button>',
                $action,
                $id,
                $t('Build the opposite scheme from this style: every colour keeps its contrast on the opposite background.'),
                $t($captured && $state->isGenerated() ? 'Generate again' : 'Generate automatically'),
            );
            if ($captured && $baseHash !== null && !$state->isSameAsBase($baseHash)) {
                $buttons .= sprintf(
                    ' <button type="submit" class="btn btn-secondary btn-sm" formaction="%s" formmethod="post" formnovalidate name="darkmode_action" value="lightweight:%d" title="%s">%s</button>',
                    $action,
                    $id,
                    $t('Load only the colour changes (about 5–15 KB gzip instead of about 45 KB). Inverse sections can differ slightly.'),
                    $t($state->lightweight ? 'Rebuild lightweight' : 'Use lightweight mode'),
                );
            }
            if ($captured && $state->lightweight) {
                $buttons .= sprintf(
                    ' <button type="submit" class="btn btn-secondary btn-sm" formaction="%s" formmethod="post" formnovalidate name="darkmode_action" value="full:%d">%s</button>',
                    $action,
                    $id,
                    $t('Use the full sheet'),
                );
            }
            if ($captured && $baseHash !== null && !$state->isSameAsBase($baseHash)) {
                $uri = clone Uri::getInstance();
                $uri->setVar('darkmode_contrast', (string) $id);
                $uri->setFragment('darkmode-contrast');
                $buttons .= sprintf(' <a class="btn btn-secondary btn-sm" data-darkmode-contrast-run href="%s">%s</a>', self::e($uri->toString()), $t('Check contrast'));
                if ($contrastId === $id) {
                    $contrast = self::contrast($platform, $texts, $state, $title);
                }
            }
            if ($captured) {
                $buttons .= sprintf(
                    ' <button type="submit" class="btn btn-danger btn-sm" formaction="%s" formmethod="post" formnovalidate name="darkmode_action" value="remove:%d">%s</button>',
                    $action,
                    $id,
                    $t('Remove alternate scheme'),
                );
            }

            $html .= sprintf(
                '<tr data-style="%1$d"><th scope="row">%2$s <span class="text-muted">(id %1$d)</span></th><td>%3$s</td><td><select class="form-select form-select-sm w-auto" name="darkmode_base[%1$d]" aria-label="%6$s">%4$s</select></td><td><div class="d-flex flex-wrap gap-2">%5$s</div></td></tr>',
                $id,
                self::e($title),
                $status,
                $options,
                $buttons,
                $t('Main style scheme'),
            );
        }

        return $html . '</tbody></table></div>' . $contrast;
    }

    /** In the site's own time zone, language and format. */
    private static function date(string $capturedAt): string
    {
        return strtotime($capturedAt) === false ? $capturedAt : Typed::string(HTMLHelper::_('date', $capturedAt, Text::_('DATE_FORMAT_LC2')));
    }

    private static function contrast(JoomlaPlatform $platform, Texts $texts, State $state, string $title): string
    {
        $html = '<div id="darkmode-contrast" data-darkmode-contrast-style="' . $state->themeId . '"><h3>' . self::e($texts->get('Contrast check: %s', $title)) . '</h3>';
        try {
            $check = $platform->store()->contrast($state);
            $platform->log('INFO', 'contrast_checked', ['theme_id' => $state->themeId, 'pairs' => $check['total']]);

            return $html . ContrastView::html($check, $state->alt(), 'table table-sm', $platform->locale()) . '</div>';
        } catch (InvalidSheet $e) {
            $platform->log('WARN', 'contrast_rejected', ['theme_id' => $state->themeId, 'reason' => $e->getMessage()]);

            return $html . '<div class="alert alert-warning">' . self::e($texts->message($e->getMessage())) . '</div></div>';
        }
    }

    protected function getLabel(): string
    {
        return '';
    }

    private static function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

// end
