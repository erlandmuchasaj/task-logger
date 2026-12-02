@use('Illuminate\Support\Js')

<x-filament-panels::page>
    <x-filament::section heading="What this does" description="Connect your own AI assistant, such as Claude, to Task Logger. It acts as you and sees only your own data.">
        <ul class="list-disc space-y-1 pl-5 text-sm text-gray-500 dark:text-gray-400">
            <li>It can answer questions about your logs, leave, manager, bank holidays and open tasks.</li>
            <li>It can log time on your tasks and request annual leave, under the same rules as the app. A leave request still waits for a decision.</li>
            <li>It never shows rates, budgets, salaries or HR details.</li>
        </ul>
    </x-filament::section>

    @if ($this->isImpersonating())
        <x-filament::section heading="Access tokens">
            <p class="text-sm text-gray-500 dark:text-gray-400">Access tokens are not available while you are viewing the app as someone else.</p>
        </x-filament::section>
    @else
        <x-filament::section heading="Access tokens" description="A token lets an agent act as you. Treat it like a password: it does not expire, and you can revoke it at any time.">
            <form wire:submit="createToken" class="flex flex-col gap-3 sm:flex-row sm:items-end">
                <div class="w-full sm:max-w-xs">
                    <label for="token-name" class="text-sm font-medium">Name</label>
                    <x-filament::input.wrapper :valid="! $errors->has('name')" class="mt-1">
                        <x-filament::input id="token-name" type="text" wire:model="name" maxlength="100" required />
                    </x-filament::input.wrapper>
                    @error('name')
                        <p class="mt-1 text-sm text-danger-600 dark:text-danger-400">{{ $message }}</p>
                    @enderror
                </div>
                <x-filament::button type="submit">Create token</x-filament::button>
            </form>

            @if ($plainToken !== null)
                <div class="mt-4 rounded-xl border border-warning-300 bg-warning-50 p-4 dark:border-warning-500/40 dark:bg-warning-500/10" x-data="{ copied: false }">
                    <p class="text-sm font-medium text-warning-800 dark:text-warning-300">Copy this token now. It is shown only once.</p>
                    <code class="mt-2 block break-all rounded-lg bg-white p-2 text-sm text-gray-900 dark:bg-gray-900 dark:text-gray-100">{{ $plainToken }}</code>
                    <x-filament::button class="mt-2" size="sm" color="gray" x-on:click="navigator.clipboard.writeText({{ Js::from($plainToken) }}); copied = true">
                        <span x-text="copied ? 'Copied' : 'Copy token'"></span>
                    </x-filament::button>
                </div>
            @endif

            <div class="mt-6 overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="border-b border-gray-200 text-gray-500 dark:border-white/10 dark:text-gray-400">
                        <tr>
                            <th class="py-2 pr-4 font-medium">Name</th>
                            <th class="py-2 pr-4 font-medium">Created</th>
                            <th class="py-2 pr-4 font-medium">Last used</th>
                            <th class="py-2 pr-4 font-medium">Status</th>
                            <th class="py-2"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200 dark:divide-white/10">
                        @forelse ($this->tokens() as $token)
                            <tr wire:key="token-{{ $token->id }}">
                                <td class="py-2 pr-4">{{ $token->name }}</td>
                                <td class="py-2 pr-4 whitespace-nowrap">{{ $token->created_at->format('d/m/Y') }}</td>
                                <td class="py-2 pr-4 whitespace-nowrap">{{ $token->last_used_at === null ? '—' : $token->last_used_at->format('d/m/Y H:i') }}</td>
                                <td class="py-2 pr-4">
                                    <x-filament::badge :color="$token->isRevoked() ? 'gray' : 'success'">{{ $token->isRevoked() ? 'Revoked' : 'Active' }}</x-filament::badge>
                                </td>
                                <td class="py-2 text-right">
                                    @unless ($token->isRevoked())
                                        <x-filament::button size="xs" color="danger" wire:click="revokeToken({{ $token->id }})" wire:confirm="Revoke this token? An agent using it stops working at once.">Revoke</x-filament::button>
                                    @endunless
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="py-4 text-gray-500 dark:text-gray-400">No tokens yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-filament::section>
    @endif

    <x-filament::section heading="Connect your agent" description="The server address is the same for every client. Replace YOUR_TOKEN with a token you made above.">
        <div class="text-sm text-gray-500 dark:text-gray-400">Server address</div>
        <code class="mt-1 block break-all text-sm">{{ $this->serverUrl() }}</code>

        <div class="mt-4 grid gap-4 lg:grid-cols-2">
            @foreach ($this->setups() as $client => $snippet)
                <div class="rounded-xl border border-gray-200 p-4 dark:border-white/10" x-data="{ copied: false }" wire:key="setup-{{ $client }}">
                    <div class="flex items-center justify-between gap-2">
                        <h3 class="text-sm font-semibold">{{ $client }}</h3>
                        <x-filament::button size="xs" color="gray" x-on:click="navigator.clipboard.writeText({{ Js::from($snippet) }}); copied = true">
                            <span x-text="copied ? 'Copied' : 'Copy'"></span>
                        </x-filament::button>
                    </div>
                    <pre class="mt-2 overflow-x-auto rounded-lg bg-gray-50 p-3 text-xs text-gray-800 dark:bg-white/5 dark:text-gray-200">{{ $snippet }}</pre>
                </div>
            @endforeach
        </div>
    </x-filament::section>

    <x-filament::section heading="Things to ask">
        <ul class="grid gap-2 text-sm sm:grid-cols-2">
            @foreach ($this->exampleQuestions() as $question)
                <li class="rounded-lg border border-gray-200 px-3 py-2 dark:border-white/10">{{ $question }}</li>
            @endforeach
        </ul>
    </x-filament::section>
</x-filament-panels::page>
