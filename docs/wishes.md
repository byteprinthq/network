# What owners of a proxy network ask for

Looked at on 2026-12-24: the Velocity documentation (configuration and player information forwarding,
docs.papermc.io/velocity), the settings BungeeCord reads (`conf/Configuration.java` in SpigotMC/BungeeCord),
which Waterfall shares, and the tools people put beside their proxy (network-wide maintenance plugins and proxy web
panels). The SpigotMC wiki refused automated reading and was not used.

| Wish | State |
|---|---|
| Put a server behind the proxy without editing files | there |
| Modern forwarding with a shared secret, legacy forwarding for BungeeCord | there |
| Legacy forwarding on Paper 26, which has no spigot.yml any more | built now (1.1.0) |
| A new forwarding secret when the old one leaked | built now (1.1.0) |
| Start or stop the whole network with one press | built now (1.1.0) |
| Restart only what needs it, proxy last; Velocity reads its file while people play | there |
| Lobby and fallback order | there |
| Addresses that lead straight to one server (forced hosts) | there |
| Rename and remove a server, take the last change back | there |
| Server list: two lines with colours, maximum players, icon | there |
| Who runs and how many people are on each server | there |
| Nobody reaches a server past the proxy (private port) and a warning when somebody can | there |
| Checks that say in words why players cannot join | there |
| Know that Waterfall gets no more updates | built now (1.1.0) |
| Network-wide maintenance mode | not possible, because only a plugin in the proxy can turn people away; the Plugins extension installs one |
| Network-wide whitelist, bans and ranks | not possible, because the proxies have none of their own; they come from plugins (LuckPerms, LiteBans) |
| Send players from one server to another | not possible from here without guessing what the proxy answered; the console takes `send all lobby` |
| HAProxy protocol, compression, rate limits, query, ping passthrough | not built, because a wrong value locks everybody out and few change them; the Files or Config page edits them |
| A second proxy on another machine sharing one player list | not possible, because neither proxy does that without a plugin and a shared database |
