<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Enums\BookletSection;
use App\Filament\Support\AdminUi;
use App\Models\BookletTemplate;
use App\Support\Validation\BookletRules;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Group;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Page;

/**
 * Settings → Booklet template: the house defaults copied into every NEW booklet
 * (welcome letter, good to know, terms, sign-off, price validity, pages shown). Existing booklets are not changed.
 *
 * @property Form $form
 */
final class BookletTemplateSettings extends Page implements HasForms
{
    use InteractsWithForms;

    private const RICH_TOOLBAR = ['bold', 'italic', 'h3', 'bulletList', 'orderedList', 'link', 'undo', 'redo'];

    protected static ?string $navigationIcon = 'heroicon-o-swatch';

    protected static ?string $navigationGroup = 'Settings';

    protected static ?string $navigationLabel = 'Booklet template';

    protected static ?string $title = 'Booklet template';

    protected static ?string $slug = 'booklet-template';

    protected static string $view = 'filament.pages.booklet-template';

    /** @var array<string, mixed> */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->can('update', BookletTemplate::current());
    }

    public function mount(): void
    {
        $this->form->fill(BookletTemplate::current()->only(['welcome_note', 'good_to_know', 'terms', 'sign_off', 'valid_days', 'sections']));
    }

    public function form(Form $form): Form
    {
        $rules = BookletRules::template();

        return $form
            ->statePath('data')
            ->columns(['lg' => 4])
            ->schema([
                Group::make()->columnSpan(['lg' => 3])->schema([
                    Section::make('Welcome letter')->schema([
                        RichEditor::make('welcome_note')->hiddenLabel()->toolbarButtons(self::RICH_TOOLBAR)->maxLength(10000)
                            ->rules($rules['welcome_note']),
                    ]),
                    AdminUi::grid([
                        Section::make('Good to know')->schema([
                            RichEditor::make('good_to_know')->hiddenLabel()->toolbarButtons(self::RICH_TOOLBAR)->maxLength(20000)
                                ->rules($rules['good_to_know']),
                        ])->span('lg'),
                        Section::make('Terms & payment')->schema([
                            RichEditor::make('terms')->hiddenLabel()->toolbarButtons(self::RICH_TOOLBAR)->maxLength(20000)
                                ->rules($rules['terms']),
                        ])->span('lg'),
                    ]),
                ]),
                Group::make()->columnSpan(['lg' => 1])->schema([
                    Section::make('Defaults')->schema([
                        TextInput::make('sign_off')->label('Letter sign-off')->maxLength(150)
                            ->placeholder('Warm regards, the Lean Global team')
                            ->tip('Shown under the welcome letter, after the consultant’s name.')
                            ->rules($rules['sign_off']),
                        TextInput::make('valid_days')->label('Prices valid for (days)')->integer()->required()->minValue(1)->maxValue(365)
                            ->tip('A new booklet’s “prices valid until” date = today + this many days.')
                            ->rules($rules['valid_days']),
                    ]),
                    Section::make('Pages shown by default')->schema([
                        CheckboxList::make('sections')->hiddenLabel()->options(BookletSection::class)
                            ->rules($rules['sections'])->nestedRecursiveRules($rules['sections.*']),
                    ]),
                ]),
            ]);
    }

    /** @return list<Action> */
    protected function getFormActions(): array
    {
        return [Action::make('save')->label('Save template')->submit('save')];
    }

    public function save(): void
    {
        BookletTemplate::current()->update($this->form->getState());

        Notification::make()->success()->title('Template saved. New booklets will use it.')->send();
    }
}
