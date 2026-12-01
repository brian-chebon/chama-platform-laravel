<?php

declare(strict_types=1);

namespace App\Domain\Statements;

use App\Domain\Groups\Models\Group;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Http\Response;

/**
 * A member statement as a PDF (SPEC §6), from the same data as the JSON statement.
 *
 * dompdf is pure PHP, so the production image needs no browser. It never fetches remote files or runs PHP from the
 * document (the package's defaults), PDF JavaScript is switched off here, and the view escapes every value, so a name
 * or description can't inject markup.
 */
final class StatementPdf
{
    private const array LOCALES = ['en', 'sw'];

    /**
     * @param  array{member: array{id: string, member_no: string, name: string}, from: string, to: string, accounts: list<array<string, mixed>>}  $statement  from MemberStatement::build()
     * @return string the PDF file
     */
    public function render(array $statement, Group $group, string $locale): string
    {
        return Pdf::loadView('statements.member', [
            'statement' => $statement,
            'group' => $group,
            'locale' => in_array($locale, self::LOCALES, true) ? $locale : 'en',
            'generatedAt' => CarbonImmutable::now($group->timezone),
        ])
            ->setPaper('a4')
            ->setOption('enable_javascript', false)
            ->output();
    }

    /**
     * The PDF as a download, for the API and the web app alike.
     *
     * @param  array{member: array{id: string, member_no: string, name: string}, from: string, to: string, accounts: list<array<string, mixed>>}  $statement
     */
    public function download(array $statement, Group $group, string $locale): Response
    {
        return new Response($this->render($statement, $group, $locale), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$this->filename($statement).'"',
        ]);
    }

    /**
     * @param  array{member: array{member_no: string}, from: string, to: string}  $statement
     */
    public function filename(array $statement): string
    {
        return "statement-{$statement['member']['member_no']}-{$statement['from']}-{$statement['to']}.pdf";
    }
}
