# AZVanillaMobs 1.4.1

## Русский

- Исправлено применение профиля выбранного вида при формировании стада: размер группы, лимиты и шанс детёнышей больше не берутся от другого кандидата.
- Счётчики естественного спавна безопасно инициализируются после очистки.
- Для фантомов проверяется итоговая высота и свободное место перед созданием.

## English

- Apply the selected species profile when creating a herd so group size, caps, and baby chance no longer come from another candidate.
- Initialize natural-spawn counters safely after cleanup.
- Validate a phantom's final height and clearance before spawning.

# AZVanillaMobs 1.4.0

## Русский

- Добавлено видовое поведение животных: белые медведи защищают детёнышей; броненосцы сворачиваются рядом с угрозой и получают 30% обычного урона; кролики убегают и прыгают; грибные коровы дают молоко и рагу, а стрижка приносит грибы; попугаев можно приручить семенами, посадить рядом с игроком и носить на плече, когда игрок крадётся.
- Добавлены группы естественного спавна, настраиваемая вероятность детёнышей, кормление подходящей едой для размножения и взросление. Профиль ограничивает численность вида в мире, включая детёнышей и потомство.
- Добавлены настройки профиля `mob-limits`, `group-sizes` и `baby-chances`; ограничения применяются и к естественным группам, и к размножению.

## English

- Add species-specific animal behaviour: polar bears protect cubs; armadillos curl near threats and take 30% of normal damage; rabbits flee and jump; mooshrooms provide milk and stew, and shearing them yields mushrooms; parrots can be tamed with seeds, told to sit, and perch on a sneaking owner's shoulder.
- Add natural herds, configurable baby chances, food-based breeding, and growth. Profiles cap each species per world, including babies and offspring.
- Add profile settings `mob-limits`, `group-sizes`, and `baby-chances`, enforced for natural groups and breeding.

# Unreleased

No unreleased changes.

# AZVanillaMobs 1.3.0

## Русский

- Добавлены нейтральные белый медведь, броненосец, кролик, муухомор и попугай. Каждый вид получил отдельные HP и урон, биомы и вес спавна по умолчанию, добычу и яйцо призыва; животные отвечают атакой только после нападения игрока.
- Частоты новых видов можно настроить в весах профиля, а урон — через `combat-damage`; значения по умолчанию работают и со старыми конфигурациями.

## English

- Add neutral polar bears, armadillos, rabbits, mooshrooms, and parrots with species-specific health and damage, default biome spawn weights, drops, and spawn eggs. They retaliate only after a player attacks them.
- Allow admins to tune spawn weights per profile and melee damage through `combat-damage`; fallback defaults also apply to existing configurations.

# AZVanillaMobs 1.2.0

## Русский

- Добавлены настраиваемые боевые способности редких архетипов; список способностей сохраняется вместе с мобом.
- Телеметрия естественного спавна теперь показывает виды мобов по миру и профилю.
- Добавлены ежедневные и недельные цели охотника с прогрессом по UUID, предметными наградами и необязательными денежными наградами через EconomyAPI.
- Добавлен журнал выдачи целей с блокировкой повторной автоматической выплаты при неопределённом результате.
- Добавлены администраторская диагностика, список наград на сверке и игровые формы бестиария/управления.

## English

- Add configurable rare-archetype combat abilities persisted with each mob.
- Extend natural-spawn telemetry with species counts by world and profile.
- Add daily and weekly UUID-based hunt goals, item rewards, and optional EconomyAPI money rewards.
- Add a durable reward-claim journal that prevents automatic duplicate payouts when an outcome is uncertain.
- Add admin diagnostics, reward review listing, and in-game bestiary/admin menus.

# AZVanillaMobs 1.1.0

## Русский

- Добавлена сохраняемая SQLite-телеметрия естественного спавна: сводка по миру за последние 24 часа и причины отказа; история телеметрии хранится до 30 дней.
- Добавлены редкие архетипы с весами выбора, индивидуальным именем, множителями здоровья/урона и бонусной добычей; выбранный архетип сохраняется в NBT моба.
- Добавлены настройки условий спавна для вида времени, уровня света, высоты, погоды и блока под точкой появления.
- Добавлен UUID-бестиарий с историей убийств по мобу, редкости, биому и измерению, а также одноразовые охотничьи значки с фильтрами по виду, редким убийствам и биому.
- Добавлены команды `/azbestiary` (`/azhunt`) и расширенная диагностика `/azm status [world]`.

## English

- Add persistent SQLite natural-spawn telemetry with per-world 24-hour summaries and rejection reasons; retain metrics for up to 30 days.
- Add weighted rare encounter archetypes with individual names, health/damage modifiers, and bonus drops; persist the selected archetype in mob NBT.
- Add per-mob spawn filters for time of day, light level, height, weather, and supporting ground block.
- Add a UUID-based bestiary tracking species, rare kills, biome, and dimension, plus one-time hunt badges filtered by species, rare kills, or biome.
- Add `/azbestiary` (`/azhunt`) and extended `/azm status [world]` diagnostics.

# AZVanillaMobs 1.0.3

## Русский

- Добавлены профили естественного спавна по мирам: категории мобов, биомные ограничения, веса, лимиты, интервалы и ограниченное число попыток только в загруженных чанках.
- Добавлены сохранение истории сна по UUID и миру для фантомов, а также редкие усиленные мобы с сохраняемыми характеристиками и бонусной добычей.
- Добавлены команды `/azm status` и `/azm reload`; команда создания мобов получила имя `/azsummon` с алиасом `/azmob`, чтобы избежать конфликтов с `/summon` других плагинов.
- Для `/azsummon` добавлен предел 20 мобов за один вызов; разбор некорректных значений профиля стал устойчивее.
- Снижены лишние сканирования сущностей; исправлены спавн страйдеров, масштабирование редкого урона, дробные веса и синтаксическая ошибка обработчика поводка.
- Превращение зомби в утопленника сохраняет состояние естественного появления и параметры редкой встречи.

Проверено: PHP 8.4 lint и smoke-запуск PHAR на PocketMine-MP 5.44.3. Живые частоты естественного спавна, сон в течение нескольких игровых суток, торговля с реальными клиентами и многопользовательская производительность требуют наблюдения на игровом сервере.

## English

- Add per-world natural spawn profiles with mob categories, biome rules, weights, caps, intervals, and bounded attempts using loaded chunks only.
- Add sleep history persisted by player UUID and world for phantom eligibility, plus rare enhanced mobs with persistent modifiers and bonus drops.
- Add `/azm status` and `/azm reload`; rename the spawn command to `/azsummon` with `/azmob` alias to avoid collisions with other plugins' `/summon` command.
- Limit `/azsummon` to 20 mobs per invocation and handle malformed profile values safely.
- Reduce unnecessary entity scans; fix Strider spawning, rare damage scaling, fractional spawn weights, and a LeashListener syntax error.
- Preserve natural-spawn and rare encounter state when a Zombie converts to a Drowned.

Validated with PHP 8.4 syntax checks and a PHAR smoke run on PocketMine-MP 5.44.3. Live natural spawn rates, sleep behavior over multiple in-game days, real-client trading, and multiplayer performance require observation on a game server.

# AZVanillaMobs 1.0.1

## Русский

- Для новой установки добавлен стандартный мир `world` в карту естественного спавна. Существующие конфиги не перезаписываются; имя мира можно изменить вручную.
- Глобальный и мировой лимиты считают только живых мобов AZVanillaMobs, а не игроков и предметы. При нескольких игроках лимиты проверяются после каждого успешного спавна.
- Исправлено распознавание песка, снега и снежного слоя при выборе биома.
- Исправлено недостижимое условие появления утопленников в воде. Водные мобы учитывают воду как в точке появления, так и под ней.
- Добавлены локальная сборка PHAR, SHA-256 и сборка в GitHub Actions.

Проверено: PHP-синтаксис 90 файлов; запуск готового PHAR на PocketMine-MP 5.44.3 / PHP 8.4.16; генерация конфига с `world`; убийство зомби создало одну награду RPGMoney Bedrock 1.1.1 с EconomyAPI 5.7.3. Проверка использовала имитацию игрока, естественный спавн и остальные виды мобов отдельно не проверялись.

## English

- Add the default `world` to the natural spawning map for new installations. Existing configs remain untouched; configure your world name manually if needed.
- Global and per-world caps count only live AZVanillaMobs, not players and items. Caps are checked after each successful spawn when multiple players are present.
- Fix sand, snow and snow-layer biome detection.
- Make drowned spawning in water reachable. Aquatic spawning recognizes water at or below the spawn location.
- Add a local PHAR builder, SHA-256 file and GitHub Actions build.

Validated: PHP syntax of 90 files; built PHAR startup on PocketMine-MP 5.44.3 / PHP 8.4.16; fresh config including `world`; a zombie kill issued one RPGMoney Bedrock 1.1.1 reward with EconomyAPI 5.7.3. The check used a simulated player; natural spawning and other mob types were not separately tested.
