<?php

declare(strict_types=1);

namespace BeeAZ\AZVanillaMobs\command;

use BeeAZ\AZVanillaMobs\Main;
use BeeAZ\AZVanillaMobs\utils\SurvivalDataStore;
use BeeAZ\AZVanillaMobs\libs\pmforms\MenuForm;
use BeeAZ\AZVanillaMobs\libs\pmforms\MenuOption;
use pocketmine\command\Command;
use pocketmine\command\CommandSender;
use pocketmine\item\Item;
use pocketmine\item\StringToItemParser;
use pocketmine\player\Player;
use pocketmine\plugin\PluginOwned;
use pocketmine\plugin\PluginOwnedTrait;

final class BestiaryCommand extends Command implements PluginOwned
{
    private const DEFAULT_GOALS = [
        'zombie_hunter' => ['title' => 'Zombie Hunter', 'mob' => 'zombie', 'target' => 25],
        'skeleton_hunter' => ['title' => 'Skeleton Hunter', 'mob' => 'skeleton', 'target' => 25],
        'desert_hunter' => ['title' => 'Desert Hunter', 'mob' => 'husk', 'biome' => 'desert', 'target' => 10],
        'rare_hunter' => ['title' => 'Rare Hunter', 'mob' => '*', 'target' => 3, 'rare' => true],
    ];

    use PluginOwnedTrait {
        PluginOwnedTrait::__construct as private __traitConstruct;
    }

    public function __construct(private readonly Main $plugin)
    {
        $this->__traitConstruct($plugin);
        parent::__construct('azbestiary', 'View your AZVanillaMobs bestiary and hunt goals', '/azbestiary [goals|claim <goal>]', ['azhunt']);
        $this->setPermission('azvanillamobs.command.bestiary');
    }

    public function execute(CommandSender $sender, string $commandLabel, array $args): bool
    {
        if (!$this->testPermission($sender)) {
            return false;
        }
        if (!$sender instanceof Player) {
            $sender->sendMessage('§cThis command can only be used in game.');
            return true;
        }

        $store = $this->plugin->getSurvivalDataStore();
        if ($store === null || !$store->isAvailable()) {
            $sender->sendMessage('§cThe bestiary is unavailable because persistent storage could not be opened.');
            return true;
        }
        $bestiary = $this->plugin->getConfig()->get('bestiary', []);
        $goals = is_array($bestiary) && is_array($bestiary['goals'] ?? null) ? $bestiary['goals'] : self::DEFAULT_GOALS;
        if (is_array($bestiary) && ($bestiary['enabled'] ?? true) === false) {
            $sender->sendMessage('§eThe bestiary is disabled in the server configuration.');
            return true;
        }

        $action = strtolower((string)($args[0] ?? ''));
        if ($action === 'claim') {
            $this->claimGoal($sender, $store, $goals, (string)($args[1] ?? ''));
            return true;
        }
        if ($action === 'goals') {
            $this->showGoals($sender, $store, $goals);
            return true;
        }
        if ($action !== '') {
            $sender->sendMessage('§eUsage: /azbestiary [goals|claim <goal>]');
            return false;
        }

        $this->openHome($sender, $store, $goals);
        return true;
    }

    private function showBestiary(Player $sender, SurvivalDataStore $store): void
    {
        $uuid = $sender->getUniqueId()->toString();
        $summary = $store->getKillSummary($uuid);
        $totals = $store->getKillTotals($uuid);
        $sender->sendMessage('§6Your AZVanillaMobs bestiary');
        $sender->sendMessage('§7Recorded kills: §f' . $totals['kills'] . ' §7| Rare kills: §f' . $totals['rare'] . ' §7| Species: §f' . $totals['species']);
        if ($summary === []) {
            $sender->sendMessage('§7No eligible kills recorded yet.');
        } else {
            foreach ($summary as $row) {
                $sender->sendMessage('§f' . ucfirst($row['mob']) . '§7: ' . $row['kills'] . ($row['rare'] > 0 ? ' §6(' . $row['rare'] . ' rare)' : ''));
            }
        }
        $biomes = $store->getBiomeSummary($uuid);
        if ($biomes !== []) {
            $habitats = array_map(static fn(array $row): string => $row['biome'] . ' (' . $row['kills'] . ')', $biomes);
            $sender->sendMessage('§7Top habitats: §f' . implode(', ', $habitats));
        }
        $sender->sendMessage('§7Use §f/azbestiary goals §7to view hunt milestones.');
    }

    /** @param array<string, mixed> $goals */
    private function openHome(Player $player, SurvivalDataStore $store, array $goals): void
    {
        $player->sendForm(new MenuForm('AZVanillaMobs', 'Bestiary and hunt goals', [
            new MenuOption('Open bestiary'),
            new MenuOption('Daily, weekly and lifetime goals'),
        ], function (Player $submitter, int $selected) use ($store, $goals): void {
            if ($selected === 0) {
                $this->showBestiary($submitter, $store);
            } else {
                $this->openGoalForm($submitter, $store, $goals);
            }
        }));
    }

    /** @param array<string, mixed> $goals */
    private function openGoalForm(Player $player, SurvivalDataStore $store, array $goals): void
    {
        $options = [];
        $ids = [];
        $uuid = $player->getUniqueId()->toString();
        foreach ($goals as $id => $definition) {
            if (!is_string($id) || preg_match('/^[a-z0-9_-]{1,48}$/i', $id) !== 1 || !is_array($definition)) {
                continue;
            }
            $period = strtolower((string)($definition['period'] ?? 'lifetime'));
            if (!in_array($period, ['daily', 'weekly', 'lifetime'], true)) {
                continue;
            }
            $target = is_numeric($definition['target'] ?? null) ? max(1, (int)$definition['target']) : 1;
            $progress = $this->goalProgress($store, $uuid, $id, $definition);
            $periodId = SurvivalDataStore::periodId($period);
            $state = $store->getHuntRewardState($uuid, $id, $periodId);
            $claimed = ($period === 'lifetime' && $store->isGoalClaimed($uuid, $id)) || in_array($state, ['paid', 'dismissed'], true);
            $review = $state !== null && !in_array($state, ['paid', 'dismissed'], true);
            $title = is_string($definition['title'] ?? null) ? $definition['title'] : $id;
            $color = $claimed ? '§a' : ($review ? '§c' : ($progress >= $target ? '§e' : '§7'));
            $options[] = new MenuOption($color . $title . ' §8' . min($progress, $target) . '/' . $target . ' §7(' . ($review ? 'review' : $period) . ')');
            $ids[] = $id;
        }
        if ($options === []) {
            $player->sendMessage('§7No hunt goals are configured.');
            return;
        }
        $player->sendForm(new MenuForm('Hunt goals', 'Select a completed goal to claim its reward. Progress is saved by UUID.', $options,
            function (Player $submitter, int $selected) use ($store, $goals, $ids): void {
                $goalId = $ids[$selected] ?? null;
                if ($goalId !== null) {
                    $this->claimGoal($submitter, $store, $goals, $goalId);
                }
            }));
    }

    /** @param array<string, mixed> $goals */
    private function showGoals(Player $player, SurvivalDataStore $store, array $goals): void
    {
        $player->sendMessage('§6Hunt milestones');
        if ($goals === []) {
            $player->sendMessage('§7No hunt goals are configured.');
            return;
        }
        foreach ($goals as $id => $definition) {
            if (!is_string($id) || preg_match('/^[a-z0-9_-]{1,48}$/i', $id) !== 1 || !is_array($definition)) {
                continue;
            }
            $target = is_numeric($definition['target'] ?? null) ? max(1, (int)$definition['target']) : 1;
            $progress = min($target, $this->goalProgress($store, $player->getUniqueId()->toString(), $id, $definition));
            $period = strtolower((string)($definition['period'] ?? 'lifetime'));
            $state = $store->getHuntRewardState($player->getUniqueId()->toString(), $id, SurvivalDataStore::periodId($period));
            $claimed = ($period === 'lifetime' && $store->isGoalClaimed($player->getUniqueId()->toString(), $id)) || in_array($state, ['paid', 'dismissed'], true);
            $review = $state !== null && !in_array($state, ['paid', 'dismissed'], true);
            $title = is_string($definition['title'] ?? null) ? $definition['title'] : $id;
            $label = $claimed ? '§aresolved' : ($review ? '§creview required' : ($progress >= $target ? '§eclaim ready' : '§7in progress'));
            $player->sendMessage('§f' . $id . ' §7— ' . $title . ': §f' . $progress . '/' . $target . ' §7(' . $period . ', ' . $label . '§7)');
        }
        $player->sendMessage('§7Claim a completed badge with §f/azbestiary claim <goal>§7.');
    }

    /** @param array<string, mixed> $goals */
    private function claimGoal(Player $player, SurvivalDataStore $store, array $goals, string $goalId): void
    {
        if ($goalId === '' || !preg_match('/^[a-z0-9_-]{1,48}$/i', $goalId) || !is_array($goals[$goalId] ?? null)) {
            $player->sendMessage('§cUnknown goal. View available goals with /azbestiary goals.');
            return;
        }
        $definition = $goals[$goalId];
        $target = is_numeric($definition['target'] ?? null) ? max(1, (int)$definition['target']) : 1;
        $uuid = $player->getUniqueId()->toString();
        $period = strtolower((string)($definition['period'] ?? 'lifetime'));
        if (!in_array($period, ['daily', 'weekly', 'lifetime'], true)) {
            $player->sendMessage('§cThis goal has an invalid period in the server configuration.');
            return;
        }
        $periodId = SurvivalDataStore::periodId($period);
        $existingState = $store->getHuntRewardState($uuid, $goalId, $periodId);
        if (($period === 'lifetime' && $store->isGoalClaimed($uuid, $goalId)) || $existingState !== null) {
            $resolved = $existingState === 'paid' || $existingState === 'dismissed'
                || ($existingState === null && $store->isGoalClaimed($uuid, $goalId));
            $player->sendMessage($resolved
                ? '§eThis hunt reward has already been resolved.'
                : '§eThis reward is reserved for review; it will not be paid automatically again.');
            return;
        }
        $progress = $this->goalProgress($store, $uuid, $goalId, $definition);
        if ($progress < $target) {
            $player->sendMessage('§eProgress: ' . min($progress, $target) . '/' . $target . '.');
            return;
        }

        if (array_key_exists('reward', $definition) && !is_array($definition['reward'])) {
            $player->sendMessage('§cThis goal has an invalid reward configuration.');
            return;
        }
        $reward = is_array($definition['reward'] ?? null) ? $definition['reward'] : [];
        if (array_key_exists('money', $reward) && !is_numeric($reward['money'])) {
            $player->sendMessage('§cThis goal reward has an invalid money amount.');
            return;
        }
        $moneyInput = array_key_exists('money', $reward) ? (float)$reward['money'] : 0.0;
        $money = round($moneyInput, 2);
        if (!is_finite($moneyInput) || $moneyInput < 0.0 || $moneyInput > 1000000000.0 || ($moneyInput > 0.0 && $money === 0.0)) {
            $player->sendMessage('§cThis goal reward has an invalid money amount.');
            return;
        }
        $items = $this->parseRewardItems($reward['items'] ?? []);
        if ($items === null) {
            $player->sendMessage('§cThis goal contains an invalid item reward. Ask an administrator to check the configuration.');
            return;
        }
        $economy = null;
        if ($money > 0.0) {
            $economy = $this->plugin->getServer()->getPluginManager()->getPlugin('EconomyAPI');
            if (!is_object($economy) || !method_exists($economy, 'isEnabled') || !$economy->isEnabled() || !method_exists($economy, 'addMoney')) {
                $player->sendMessage('§cThis reward needs a compatible, enabled EconomyAPI. The goal was not claimed.');
                return;
            }
        }
        if ($items !== [] && !$player->getInventory()->canAddItem(...$items)) {
            $player->sendMessage('§eClear inventory space before claiming this item reward.');
            return;
        }

        $hasReward = $money > 0.0 || $items !== [];
        if (!$hasReward && $period === 'lifetime') {
            if (!$store->claimGoal($uuid, $goalId)) {
                $player->sendMessage('§eThis hunt badge has already been claimed.');
                return;
            }
        } else {
            $rewardJson = json_encode(['money' => $money, 'items' => array_map(static fn(Item $item): array => [
                'id' => $item->getVanillaName(), 'count' => $item->getCount(),
            ], $items)], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            if (!$store->reserveHuntReward($uuid, $goalId, $periodId, $rewardJson)) {
                $player->sendMessage('§eThis hunt reward is already claimed or reserved for review.');
                return;
            }
            if (!$store->setHuntRewardState($uuid, $goalId, $periodId, 'reserved', 'paying')) {
                $player->sendMessage('§cThe reward was reserved but could not be started. Contact an administrator; it will not be retried automatically.');
                return;
            }
            if ($money > 0.0) {
                try {
                    $result = $economy->addMoney($player->getName(), $money, false, 'AZVanillaMobs Hunt Goal');
                    $apiClass = 'onebone\\economyapi\\EconomyAPI';
                    $successValue = defined($apiClass . '::RET_SUCCESS') ? constant($apiClass . '::RET_SUCCESS') : 1;
                    if ($result !== $successValue) {
                        $knownFailures = [];
                        foreach (['RET_NO_ACCOUNT', 'RET_CANCELLED', 'RET_NOT_FOUND', 'RET_INVALID'] as $constantName) {
                            if (defined($apiClass . '::' . $constantName)) $knownFailures[] = constant($apiClass . '::' . $constantName);
                        }
                        $state = in_array($result, $knownFailures, true) ? 'failed' : 'uncertain';
                        $store->setHuntRewardState($uuid, $goalId, $periodId, 'paying', $state);
                        $player->sendMessage($state === 'failed'
                            ? '§cEconomyAPI rejected the reward. This claim is closed; ask an administrator to review it.'
                            : '§cEconomyAPI did not confirm the reward. It is reserved for manual review and will not be repeated.');
                        return;
                    }
                } catch (\Throwable $error) {
                    $store->setHuntRewardState($uuid, $goalId, $periodId, 'paying', 'uncertain');
                    $this->plugin->getLogger()->error('Hunt reward payout is uncertain for ' . $uuid . ' / ' . $goalId . ' / ' . $periodId);
                    $this->plugin->getLogger()->logException($error);
                    $player->sendMessage('§cReward payout needs manual review and will not be repeated automatically.');
                    return;
                }
            }
            foreach ($items as $item) {
                if ($player->getInventory()->addItem($item) !== []) {
                    $store->setHuntRewardState($uuid, $goalId, $periodId, 'paying', 'uncertain');
                    $player->sendMessage('§cReward delivery is incomplete and has been reserved for manual review.');
                    return;
                }
            }
            if (!$store->setHuntRewardState($uuid, $goalId, $periodId, 'paying', 'paid')) {
                $this->plugin->getLogger()->error('Hunt reward was delivered but could not be finalized: ' . $uuid . ' / ' . $goalId . ' / ' . $periodId);
                $player->sendMessage('§cReward was delivered, but its receipt needs manual review.');
                return;
            }
        }
        $title = is_string($definition['title'] ?? null) ? $definition['title'] : $goalId;
        $player->sendMessage('§aHunt goal claimed: §f' . $title);
    }

    /** @param array<string, mixed> $definition */
    private function goalProgress(SurvivalDataStore $store, string $uuid, string $goalId, array $definition): int
    {
        $period = strtolower((string)($definition['period'] ?? 'lifetime'));
        if (in_array($period, ['daily', 'weekly'], true)) {
            return $store->getPeriodicGoalProgress($uuid, $goalId, $period);
        }
        $mob = is_string($definition['mob'] ?? null) ? SurvivalDataStore::normalizeMobId($definition['mob']) : '*';
        $biome = is_string($definition['biome'] ?? null) ? $definition['biome'] : '*';
        return $store->getKillCount($uuid, $mob, ($definition['rare'] ?? false) === true, $biome);
    }

    /** @return list<Item>|null */
    private function parseRewardItems(mixed $entries): ?array
    {
        if (!is_array($entries)) {
            return null;
        }
        $items = [];
        foreach ($entries as $entry) {
            if (!is_array($entry) || !is_string($entry['item'] ?? null) || !is_numeric($entry['amount'] ?? null)) {
                return null;
            }
            $amountInput = (float)$entry['amount'];
            $amount = (int)$amountInput;
            if (!is_finite($amountInput) || $amountInput !== (float)$amount || $amount < 1 || $amount > 2304) {
                return null;
            }
            $item = StringToItemParser::getInstance()->parse($entry['item']);
            if ($item === null) {
                return null;
            }
            while ($amount > 0) {
                $stack = clone $item;
                $count = min($amount, $stack->getMaxStackSize());
                $stack->setCount($count);
                $items[] = $stack;
                $amount -= $count;
            }
        }
        return $items;
    }
}
