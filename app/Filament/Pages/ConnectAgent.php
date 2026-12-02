<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Domain\Identity\Actions\CreateAccessToken;
use App\Domain\Identity\Actions\RevokeAccessToken;
use App\Domain\Identity\Models\AccessToken;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Permissions;
use App\Domain\Identity\Support\ActivityContext;
use App\Filament\Support\ActionErrors;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use UnitEnum;

/**
 * D-93: where an employee connects their own AI agent. The page makes and revokes access tokens through the Actions
 * and shows how to connect the agent to the MCP endpoint. The plain token exists only in this component, once.
 */
final class ConnectAgent extends Page
{
    public string $name = 'Claude Code';

    #[Locked]
    public ?string $plainToken = null;

    protected static ?string $slug = 'connect-agent';

    protected string $view = 'filament.pages.connect-agent';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCommandLine;

    protected static string|UnitEnum|null $navigationGroup = 'Work';

    protected static ?int $navigationSort = 90;

    protected static ?string $navigationLabel = 'Connect your AI agent';

    protected static ?string $title = 'Connect your AI agent';

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->can(Permissions::MCP_USE);
    }

    public function mount(): void
    {
        abort_unless(self::canAccess(), 403);
    }

    public function createToken(): void
    {
        abort_unless(self::canAccess(), 403);

        try {
            $this->plainToken = resolve(CreateAccessToken::class)->handle($this->user(), $this->name)->plainTextToken;
        } catch (ValidationException $validationException) {
            ActionErrors::report($this, $validationException, prefix: '');

            return;
        }

        Notification::make()->title('Access token created')->success()->send();
    }

    public function revokeToken(int $tokenId): void
    {
        abort_unless(self::canAccess(), 403);

        // The id comes from the browser, so only a token this person owns can be found.
        $token = AccessToken::query()->whereMorphedTo('tokenable', $this->user())->findOrFail($tokenId);

        resolve(RevokeAccessToken::class)->handle($this->user(), $token);
        $this->plainToken = null;

        Notification::make()->title('Access token revoked')->success()->send();
    }

    /** @return Collection<int, AccessToken> */
    public function tokens(): Collection
    {
        return AccessToken::query()->whereMorphedTo('tokenable', $this->user())->latest('id')->get();
    }

    /** D-93: nobody makes a token while impersonating, so the section is not shown. */
    public function isImpersonating(): bool
    {
        return resolve(ActivityContext::class)->impersonatorId() !== null;
    }

    public function serverUrl(): string
    {
        return url('/mcp');
    }

    /** @return array<string, string> client => the snippet to paste, with the new token in place of the placeholder when there is one */
    public function setups(): array
    {
        $url = $this->serverUrl();
        $token = $this->plainToken ?? 'YOUR_TOKEN';
        $json = fn (array $config): string => (string) json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        // mcp-remote refuses a plain http address unless told otherwise, and local development runs on http.
        $bridgeFlags = str_starts_with($url, 'http://') ? ['--allow-http'] : [];

        return [
            'Claude Code' => "claude mcp add --transport http task-logger {$url} --header \"Authorization: Bearer {$token}\"",
            'Claude Desktop' => $json(['mcpServers' => ['task-logger' => [
                'command' => 'npx',
                'args' => ['mcp-remote', $url, ...$bridgeFlags, '--header', 'Authorization:${AUTH_HEADER}'],
                'env' => ['AUTH_HEADER' => "Bearer {$token}"],
            ]]]),
            'Cursor' => $json(['mcpServers' => ['task-logger' => ['url' => $url, 'headers' => ['Authorization' => "Bearer {$token}"]]]]),
            'VS Code' => $json(['servers' => ['task-logger' => ['type' => 'http', 'url' => $url, 'headers' => ['Authorization' => "Bearer {$token}"]]]]),
        ];
    }

    /** @return list<string> */
    public function exampleQuestions(): array
    {
        return [
            'Have I logged any time today?',
            'What did I log yesterday?',
            'How many days of annual leave do I have left?',
            'Who is my manager?',
            'Is next Monday a bank holiday?',
            'What should I work on next?',
            'Log 2 hours on the login task for today.',
            'Request annual leave from 1 June to 5 June.',
        ];
    }

    private function user(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }
}
