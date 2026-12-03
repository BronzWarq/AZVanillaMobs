# 🐾 AZVanillaMobs

Release **1.3.0** targets PocketMine-MP 5.44.x and PHP 8.4; see the [release notes](docs/releases/v1.3.0.md). It adds five defensive animal species with distinct health and damage, default biome spawns, drops, and spawn eggs. Existing `config.yml` files are not overwritten; the new species receive built-in spawn defaults, and their weights and damage can be adjusted in the configuration.

The current unreleased development adds unique animal behaviour, correct food-based breeding for breedable species, baby growth, and natural herds. Profile settings cap species per world and tune group size and the chance of baby spawns; those caps also apply to offspring.

The plugin uses the standard `EntityDeathEvent` and is compatible with [RPGMoney Bedrock](https://github.com/BronzWarq/RPGMoney) through EconomyAPI for optional hunt-goal money rewards; both economy plugins remain optional for mob spawning. Installing another plugin that registers the same mob types may cause conflicts.

Download the PHAR from the [fork's releases](https://github.com/BronzWarq/AZVanillaMobs/releases). To build it yourself, use PHP 8.4 with Phar:

```sh
php -d phar.readonly=0 tools/build.php
```

The PHAR and its SHA-256 checksum will appear in `dist/`. The original author is BeeAZ; the MIT license is retained.


<p align="center">
  <img src="https://github.com/BeeAZ-pm-pl/AZVanillaMobs/blob/master/icon.png" width="140" height="140" alt="AZVanillaMobs Icon">
</p>

<p align="center">
  <b>Highly optimized vanilla mobs plugin for PocketMine-MP 5</b>
</p>

<p align="center">
  Bring true vanilla mob AI, combat, spawning, and gameplay mechanics to your server.
</p>

---

# ✨ Features

## 🧠 Advanced Vanilla AI
- Optimized AI system for better server performance
- Smart movement and pathfinding
- Swimming, flying, jumping, and cliff avoidance
- Improved fish swimming AI
- Better hostile mob targeting behavior

## ⚔️ Vanilla Combat System
- Built-in mob damage values with optional `combat-damage` overrides in `config.yml`
- Cave Spider poison attacks
- Wither Skeleton applies Wither effect
- Husk applies Hunger effect
- Snow Golems attack hostile mobs using snowballs
- Attack animations and realistic combat mechanics

## 🌍 Natural Vanilla Spawning
- Vanilla-style mob spawning system
- Passive mobs spawn during daytime
- Hostile mobs spawn at night
- Aquatic mobs spawn in water
- Nether and End exclusive spawning
- Nighttime Phantom spawning above the ground after the configured number of days without sleep
- Per-world spawn profiles with mob weights, biome restrictions, category controls, and spawn caps
- Bounded spawn attempts that use only already-loaded chunks
- Optional rare hostile encounters with persistent health/damage settings and bonus drops
- Five animals with distinct behaviour: polar bears protect cubs, armadillos roll and resist damage, rabbits flee and jump, mooshrooms provide milk and mushrooms, and parrots can be tamed and perch on a sneaking owner's shoulder
- Natural herds with configurable group size and baby chance; breedable animals can breed and babies grow over time
- Polar bears defend nearby cubs from hostile players; per-profile species caps include naturally spawned mobs, babies, and bred offspring
- New wildlife spawns by default in matching biomes; per-profile weights let admins tune or disable each species
- Weighted rare archetypes with separate names, stats, and bonus drops
- Configurable rare melee abilities: poison, wither, knockback, and life drain
- Per-mob spawn conditions for time, light level, height, weather, and supporting terrain
- Persistent spawn telemetry with 24-hour world, profile, and species summaries
- UUID-based bestiary, habitat history, lifetime badges, and UTC-based daily/weekly hunt goals
- Optional item rewards and EconomyAPI money rewards for completed goals; ambiguous payouts are held for manual review and never automatically repeated
- In-game player and admin menus powered by the bundled PMForms library
- Distant natural hostile mobs despawn without removing named, interacted, leashed, mounted, or rare mobs

## 🌊 Aquatic Features
- Improved fish AI and movement
- Added fish bucket variants:
  - Cod Bucket
  - Salmon Bucket
  - Tropical Fish Bucket
  - Pufferfish Bucket
- Fish, axolotls, and tadpoles can be captured with a water bucket

## ☠️ Mob Mechanics
- Zombie → Drowned conversion
- Undead burn in sunlight
- Random armor equipment
- Vanilla loot tables
- XP drops
- Cooked drops from fire deaths
- Adult defensive wildlife reacts to players near young; rabbits flee instead of fighting. Species-specific HP and damage can be tuned in `combat-damage`

## 🐴 Interactive Mobs
- Rideable mobs support
- Horse armor support
- Wolf taming system
- Cat taming system
- Villager professions and leveling
- Piglin bartering
- Tamed, interacted, leashed, and mounted mobs are saved as persistent entities

---

# 📦 Included Entities

## 🌳 Overworld
Zombie, Skeleton, Creeper, Spider, Cave Spider, Phantom, Villager, Iron Golem, Snow Golem, Fish, Axolotl, Bee, Camel, Frog, Sniffer, Allay, Polar Bear, Armadillo, Rabbit, Mooshroom, Parrot, and many more.

## 🔥 Nether
Piglin, Piglin Brute, Blaze, Ghast, Hoglin, Zoglin, Magma Cube, Wither Skeleton, Strider, and more.

## 🟣 The End
Enderman, Shulker, Endermite, Ender Dragon.

> Includes 70+ vanilla entity types and projectiles.

---

# ⚡ Performance Optimized

AZVanillaMobs is built specifically for PocketMine-MP performance:

- Distributed AI updates
- Lightweight entity processing
- Optimized pathfinding
- Reduced CPU usage
- Multiplayer friendly

---

# 🐛 Recent Improvements

- Fixed fish getting stuck against walls
- Fixed delayed Creeper explosions
- Fixed Creeper explosion visual glitches in water
- Improved mob AI and movement behavior
- Improved vanilla gameplay accuracy

---

# 🔧 Commands

| Command | Description |
|---|---|
| `/azsummon <mob> [amount]` (`/azmob`) | Spawn 1–20 AZVanillaMobs using a dedicated command name |
| `/azkill <@e|mob>` | Remove plugin entities |
| `/azm status [world]` | Inspect mob counts and persisted 24-hour spawn metrics, optionally for one world |
| `/azm menu` | Open the in-game admin menu |
| `/azm diagnose` | Check configuration, storage, worlds, and optional economy integrations |
| `/azm pending` | List hunt rewards that need manual review |
| `/azm resolve <uuid> <goal> <period> paid` or `dismiss` | Close a reward claim after checking its external payout |
| `/azm reload` | Reload configuration and report invalid settings to the server log |
| `/azbestiary` (`/azhunt`) | Open the in-game bestiary and hunt goals; `/azbestiary claim <goal>` remains available |

---

# ⚙️ Configuration

```yaml
worlds:
  "world": {dimension: "overworld", profile: "survival"}
  "nether": {dimension: "nether", profile: "survival"}
  "the_end": {dimension: "the_end", profile: "survival"}

global-mob-cap: 200
per-world-mob-cap: 70

phantom-sleep:
  nights-without-sleep: 3

spawn-profiles:
  survival:
    interval-seconds: 5
    attempts-per-player: 1
    max-attempts-per-cycle: 40
    min-player-distance: 24
    max-player-distance: 48
    per-world-mob-cap: 70
    natural-hostile-despawn-distance: 128
    categories: [hostile, passive, aquatic]
    mob-weights:
      zombie: 10
      skeleton: 10
      phantom: 2
    mob-limits:
      polar_bear: 8
      armadillo: 12
      rabbit: 24
      mooshroom: 8
      parrot: 16
    group-sizes:
      polar_bear: [2, 3]
      armadillo: [2, 3]
      rabbit: [2, 4]
      mooshroom: [2, 3]
      parrot: [2, 3]
    baby-chances:
      polar_bear: 0.15
      armadillo: 0.15
      rabbit: 0.2
      mooshroom: 0.15
      parrot: 0.15
    mob-biomes:
      husk: [desert, "badlands*"]
    mob-conditions:
      skeleton:
        time: [dusk, night]
        max-light: 7
        min-y: 50
        ground-blocks: [stone, deepslate]
    rare-encounters:
      enabled: false
      chance: 0.01
      max-per-world: 2
      health-multiplier: 1.5
      damage-multiplier: 1.15
      bonus-drop: {item: diamond, amount: 1, chance: 0.1}
      archetypes:
        brute:
          display-name: Ancient
          weight: 3
          health-multiplier: 2.0
          damage-multiplier: 1.3
          abilities: [heavy_strike, life_drain]
          bonus-drop: {item: gold_ingot, amount: 2, chance: 0.5}

bestiary:
  enabled: true
  only-natural-kills: true
  goals:
    zombie_hunter: {title: Zombie Hunter, mob: zombie, target: 25}
    desert_hunter: {title: Desert Hunter, mob: husk, biome: desert, target: 10}
    daily_slayer:
      title: Daily Slayer
      mob: zombie
      target: 10
      period: daily
      reward:
        items: [{item: golden_apple, amount: 1}]
    weekly_rare_hunter:
      title: Weekly Rare Hunter
      mob: '*'
      target: 2
      rare: true
      period: weekly
      reward:
        items: [{item: emerald, amount: 3}]
```

`time` supports `day`, `dawn`, `dusk`, and `night`; light values range from 0 to 15. `ground-blocks` accepts block names and `*`/`?` patterns. Hunt goals can count a mob ID, all species (`mob: "*"`), rare kills (`rare: true`), and optionally a biome. Set `period` to `daily` or `weekly` to track progress by UUID using UTC calendar periods; omit it for a lifetime goal. Rewards may include `items` and optional `money` (requires a compatible EconomyAPI plugin). A claim is reserved before payout; uncertain payouts are visible to admins with `/azm pending` and are never automatically replayed.

For animal herds, `group-sizes` accepts a fixed number or `[minimum, maximum]` (1–8), `baby-chances` accepts a value from `0` to `1`, and `mob-limits` sets each species' per-world maximum. The cap counts adults, babies, and bred offspring. Each setting can be overridden separately in every spawn profile.

Legacy world values such as `"world": "overworld"` remain supported. See [the survival-server guide](docs/SURVIVAL_GUIDE.md) for profile tuning and optional RPGMoney setup.

---

# 🚀 Installation

1. Download the PHAR from the fork release
2. Put the `.phar` file into the `plugins/` folder
3. Start the server
4. Configure `plugin_data/AZVanillaMobs/config.yml`
5. Restart the server

---

# 📌 Compatibility

- PocketMine-MP 5.44.x tested (API 5.x)
- API 5.0.0+
- PHP 8+

---

# ❤️ Credits

Developed by **BeeAZ**

Made for servers that want a true vanilla mob experience on PocketMine-MP.
