<?php

declare(strict_types=1);

namespace BeeAZ\AZVanillaMobs\command;

use BeeAZ\AZVanillaMobs\Main;
use BeeAZ\AZVanillaMobs\libs\pmforms\MenuForm;
use BeeAZ\AZVanillaMobs\libs\pmforms\MenuOption;
use pocketmine\command\Command;
use pocketmine\command\CommandSender;
use pocketmine\player\Player;
use pocketmine\plugin\PluginOwned;
use pocketmine\plugin\PluginOwnedTrait;

final class AZVanillaMobsCommand extends Command implements PluginOwned
{
    use PluginOwnedTrait {
        PluginOwnedTrait::__construct as private __traitConstruct;
    }

    public function __construct(private Main $plugin)
    {
        $this->__traitConstruct($plugin);
        parent::__construct('azm', 'AZVanillaMobs administration', '/azm <menu|status [world]|diagnose|pending|reload>', ['azvanillamobs']);
        $this->setPermission('azvanillamobs.command.admin');
    }

    public function execute(CommandSender $sender, string $commandLabel, array $args): bool
    {
        if (!$this->testPermission($sender)) {
            return false;
        }
        $subcommand = strtolower((string)($args[0] ?? 'status'));
        if ($subcommand === 'reload') {
            $this->plugin->reloadConfig();
            $this->plugin->validateConfiguration();
            $sender->sendMessage('§aAZVanillaMobs configuration reloaded. Check the server log for configuration warnings.');
            return true;
        }
        if ($subcommand === 'menu') {
            if (!$sender instanceof Player) {
                $sender->sendMessage('§eThe admin menu is available in game.');
                return true;
            }
            $this->openMenu($sender);
            return true;
        }
        if ($subcommand === 'diagnose' || $subcommand === 'diagnostics') {
            $this->showDiagnostics($sender);
            return true;
        }
        if ($subcommand === 'pending') {
            $this->showPendingRewards($sender);
            return true;
        }
        if ($subcommand === 'resolve') {
            $this->resolveReward($sender, $args);
            return true;
        }
        if ($subcommand !== 'status') {
            $sender->sendMessage('§eUsage: /azm <menu|status [world]|diagnose|pending|resolve <uuid> <goal> <period> <paid|dismiss>|reload>');
            return false;
        }

        $this->showStatus($sender, isset($args[1]) ? trim((string)$args[1]) : null);
        return true;
    }

    private function showStatus(CommandSender $sender, ?string $worldFilter): void
    {
        $status = $this->plugin->getSpawnerStatus();
        if ($status === []) {
            $sender->sendMessage('§eSpawner status is not available yet.');
            return;
        }
        $worldCounts = $status['worlds'] ?? [];
        $worldSummary = [];
        foreach (is_array($worldCounts) ? $worldCounts : [] as $world => $count) {
            $worldSummary[] = (string)$world . ': ' . (int)$count;
        }
        $sender->sendMessage('§6AZVanillaMobs status');
        $sender->sendMessage('§7Mobs: §f' . (int)($status['total'] ?? 0) . ' §7| Attempts: §f' . (int)($status['attempts'] ?? 0) . ' §7| Spawned: §f' . (int)($status['spawned'] ?? 0) . ' §7| Rejected: §f' . (int)($status['failed'] ?? 0));
        $sender->sendMessage('§7Worlds: §f' . ($worldSummary === [] ? 'none scanned yet' : implode(', ', $worldSummary)));
        $sender->sendMessage('§7Rare: §f' . array_sum(is_array($status['rare'] ?? null) ? $status['rare'] : []) . ' §7| Natural despawns: §f' . (int)($status['despawned'] ?? 0) . ' §7| Last cycle: §f' . (float)($status['last-cycle-ms'] ?? 0.0) . ' ms');
        $liveSpecies = is_array($status['species'] ?? null) ? $status['species'] : [];
        arsort($liveSpecies);
        $liveSpecies = array_slice($liveSpecies, 0, 8, true);
        if ($liveSpecies !== []) {
            $parts = [];
            foreach ($liveSpecies as $species => $count) $parts[] = $species . ': ' . (int)$count;
            $sender->sendMessage('§7Current species: §f' . implode(', ', $parts));
        }

        $store = $this->plugin->getSurvivalDataStore();
        if ($store !== null && $store->isAvailable()) {
            $telemetry = $store->getSpawnTelemetrySummary($worldFilter);
            $scope = $worldFilter === null ? 'all worlds' : 'world ' . $worldFilter;
            $sender->sendMessage('§7Persisted last 24h (' . $scope . '): §f' . $telemetry['attempts'] . ' attempts, ' . $telemetry['spawned'] . ' spawned, ' . $telemetry['rejected'] . ' rejected; average cycle §f' . $telemetry['average_ms'] . ' ms, max §f' . $telemetry['max_ms'] . ' ms.');
            $rejections = $telemetry['rejections'];
            if ($telemetry['spawn_types'] !== []) {
                $parts = [];
                foreach ($telemetry['spawn_types'] as $species => $count) $parts[] = $species . ': ' . $count;
                $sender->sendMessage('§7Top spawned species (24h): §f' . implode(', ', $parts));
            }
            $profileSpecies = $telemetry['spawn_types_by_profile'];
            uasort($profileSpecies, static fn(array $left, array $right): int => array_sum($right) <=> array_sum($left));
            foreach (array_slice($profileSpecies, 0, 5, true) as $profile => $speciesCounts) {
                $parts = [];
                foreach ($speciesCounts as $species => $count) $parts[] = $species . ': ' . $count;
                $sender->sendMessage('§7Profile ' . $profile . ' (24h): §f' . implode(', ', $parts));
            }
        } else {
            $sender->sendMessage('§ePersistent telemetry is unavailable; showing in-memory counters only.');
            $rejections = is_array($status['rejections'] ?? null) ? $status['rejections'] : [];
        }
        arsort($rejections);
        $rejections = array_slice($rejections, 0, 5, true);
        if ($rejections !== []) {
            $summary = [];
            foreach ($rejections as $reason => $count) {
                $summary[] = $reason . ': ' . (int)$count;
            }
            $sender->sendMessage('§7Top spawn rejection reasons: §f' . implode(', ', $summary));
        }
    }

    private function showDiagnostics(CommandSender $sender): void
    {
        $diagnostics = $this->plugin->getDiagnosticsSnapshot();
        $sender->sendMessage('§6AZVanillaMobs diagnostics');
        $sender->sendMessage('§7Configuration: ' . ($diagnostics['configuration_valid'] ? '§aOK' : '§c' . $diagnostics['configuration_warnings'] . ' warning(s)') . ' §7| SQLite: ' . ($diagnostics['database_available'] ? '§aavailable' : '§cdisabled'));
        $sender->sendMessage('§7Worlds: §f' . $diagnostics['loaded_configured_worlds'] . '/' . $diagnostics['configured_worlds'] . ' loaded §7| Profiles: §f' . $diagnostics['spawn_profiles'] . ' §7| Rare enabled: §f' . $diagnostics['rare_profiles']);
        if ($diagnostics['missing_worlds'] !== []) $sender->sendMessage('§eConfigured worlds not loaded: §f' . implode(', ', $diagnostics['missing_worlds']));
        $sender->sendMessage('§7Global mob cap: §f' . $diagnostics['global_cap'] . ' §7| EconomyAPI: ' . ($diagnostics['economy_api'] ? '§aavailable' : '§7not installed') . ' §7| RPGMoney Bedrock: ' . ($diagnostics['rpgmoney'] ? '§aavailable' : '§7not installed'));
        $sender->sendMessage('§7Hunt rewards needing review: §f' . $diagnostics['pending_rewards']);
    }

    private function showPendingRewards(CommandSender $sender): void
    {
        $store = $this->plugin->getSurvivalDataStore();
        if ($store === null || !$store->isAvailable()) {
            $sender->sendMessage('§cPersistent storage is unavailable; reward claims cannot be inspected.');
            return;
        }
        $pending = $store->getUnresolvedHuntRewards();
        if ($pending === []) {
            $sender->sendMessage('§aThere are no hunt rewards waiting for review.');
            return;
        }
        $sender->sendMessage('§6Hunt rewards requiring manual review (no automatic retries):');
        foreach ($pending as $row) {
            $reward = json_decode($row['reward_json'], true);
            $rewardParts = [];
            if (is_array($reward)) {
                if (is_numeric($reward['money'] ?? null) && (float)$reward['money'] > 0.0) $rewardParts[] = 'money ' . (float)$reward['money'];
                foreach (is_array($reward['items'] ?? null) ? $reward['items'] : [] as $item) {
                    if (is_array($item) && is_string($item['id'] ?? null)) $rewardParts[] = $item['id'] . ' x' . (int)($item['count'] ?? 0);
                }
            }
            $sender->sendMessage('§7' . $row['player_uuid'] . ' §f' . $row['goal_id'] . ' / ' . $row['period_id'] . ' §e' . $row['status'] . ' §7[' . implode(', ', $rewardParts) . ']');
        }
    }

    /** @param array<int, mixed> $args */
    private function resolveReward(CommandSender $sender, array $args): void
    {
        $uuid = strtolower((string)($args[1] ?? ''));
        $goalId = (string)($args[2] ?? '');
        $periodId = (string)($args[3] ?? '');
        $resolution = strtolower((string)($args[4] ?? ''));
        if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $uuid) !== 1
            || preg_match('/^[a-z0-9_-]{1,48}$/i', $goalId) !== 1
            || !preg_match('/^(?:lifetime|[0-9]{4}-[0-9]{2}(?:-[0-9]{2})?)$/', $periodId)
            || !in_array($resolution, ['paid', 'dismiss'], true)) {
            $sender->sendMessage('§eUsage: /azm resolve <uuid> <goal> <period> <paid|dismiss>');
            return;
        }
        $store = $this->plugin->getSurvivalDataStore();
        if ($store === null || !$store->isAvailable()) {
            $sender->sendMessage('§cPersistent storage is unavailable.');
            return;
        }
        $current = $store->getHuntRewardState($uuid, $goalId, $periodId);
        if (!in_array($current, ['reserved', 'paying', 'uncertain', 'failed'], true)) {
            $sender->sendMessage('§eNo unresolved reward claim matches those identifiers.');
            return;
        }
        $target = $resolution === 'paid' ? 'paid' : 'dismissed';
        if (!$store->setHuntRewardState($uuid, $goalId, $periodId, $current, $target)) {
            $sender->sendMessage('§cCould not update the reward claim.');
            return;
        }
        $sender->sendMessage($target === 'paid'
            ? '§aClaim marked paid after manual reconciliation.'
            : '§eClaim dismissed; the reward is closed and cannot be claimed again.');
    }

    private function openMenu(Player $player): void
    {
        $player->sendForm(new MenuForm('AZVanillaMobs Admin', 'Select a report to view.', [
            new MenuOption('Spawner status and species'),
            new MenuOption('Configuration and integrations'),
            new MenuOption('Hunt rewards for review'),
        ], function (Player $submitter, int $selected): void {
            if ($selected === 0) $this->showStatus($submitter, null);
            elseif ($selected === 1) $this->showDiagnostics($submitter);
            elseif ($selected === 2) $this->showPendingRewards($submitter);
        }));
    }
}
