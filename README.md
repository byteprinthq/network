# Network

Connect your Minecraft servers behind one proxy without editing a file by hand.

Made by [Zrzur](https://zrzur.com), part of [Byteprint](https://github.com/byteprinthq): extensions and a new look for Pterodactyl v2.

![The page of a proxy: three servers behind one address](art/page.webp)

## What you get

A page "Proxy network" on every server that runs Velocity, BungeeCord or Waterfall:

- **A drawing of the network**: the proxy, the servers behind it, the order in which people are sent, and which one is the lobby. Drag it into another
  order with the mouse, a finger or the arrow keys. Every server shows whether it runs and how many people are on it.
- **Add a server with one press.** Choose one of your servers. The addresses, the forwarding, the shared secret and `online-mode` are filled in on both
  sides: `velocity.toml` or `config.yml` on the proxy; `server.properties`, `config/paper-global.yml`, `paper.yml`, `spigot.yml` or
  `config/FabricProxy-Lite.toml` on the server.
- **You see every changed line first.** Comments, order and settings of others stay. Secrets are shown as dots. One press takes the last
  change back, also for the port of a server that was moved to a private one.
- **What still has to restart**, and a button that does it one after the other, the proxy last. Velocity can read its settings while people play, so for
  changes on the proxy alone nobody is thrown out.
- **Addresses** such as `creative.example.com` that lead directly to one server.
- **How the network looks in the server list**: two lines with colours and a preview, the number of players, the icon.
- **Checks in plain sentences, with a repair** where one is possible.
- **Start all and Stop all** with one press: the proxy starts last and stops first.
- **A new forwarding secret** with one press, written to the proxy and every server behind it, when the old one got into the wrong hands.

On the servers behind it, the same page shows which network they belong to, or offers to add them to one.

### The danger with online-mode=false

A server behind a proxy no longer asks Mojang who somebody is. Whoever reaches it without the proxy can join under any name, also yours. Network checks
whether such a server can be reached without the proxy and offers what really helps:

- **Paper 1.13 and newer, Fabric with FabricProxy-Lite, behind Velocity**: the server asks for the shared secret and refuses everybody who does not come from
  your proxy.
- **Spigot and older ones, or BungeeCord in front**: they cannot check this. The way out is a private port, which only the proxy finds. An administrator can
  move the server there with one press, or allow people to do it themselves.

### The secret of Velocity lies on every server behind it

With modern forwarding, the proxy and each server know the same secret. It stands in a file of each server (`config/paper-global.yml` on Paper). **Whoever may
read the files of one of them can read it and, where they reach a port, join any server of this network as any player.** That is how Velocity works, and no
panel can change it. So add only servers whose people you trust: subusers with the right to read files, and everybody who may put plugins there. Network says so
before it writes, with the number of others who may read the files. To be safe again after somebody left: put a new secret into `forwarding.secret` on the
proxy, and repair each server on the page.

So that the last change can be undone, the panel keeps the lines that were taken out, in its own database, encrypted with the key of the panel, for 30 days at
most. Nothing is kept on the servers. A secret that did not change is never among them.

## Every feature in pictures

### Start on a proxy

A proxy with nothing behind it offers to add a server.

![An empty proxy network with a button to add a server](art/empty.webp)

### Add servers

Tick your Minecraft servers and give each a name people can type.

![Dialog with Hub, Minigames and Skyblock ticked](art/add.webp)

### See every changed line first

Nothing is written before you saw it. Secrets are shown as dots.

![The changed lines of velocity.toml and paper-global.yml](art/changes.webp)

### See the network

The drawing shows the proxy, the servers, their order and whether they run.

![A Velocity proxy with three servers behind it](art/page.webp)

### Restart what needs it

The page names what still runs with old settings and asks before it restarts.

![Question whether to restart four servers one after the other](art/ask.webp)

### Watch the restart

The servers restart one after the other, the proxy last.

![The restart getting ready above the drawing](art/restart.webp)

### Work on one server

Each server has a menu.

![Menu of one server with move, name, open and take out](art/menu.webp)

### Change the order

Drag a server, or use the arrow keys. Then look at the changes and save them.

![Two servers in a new order with buttons to discard or review](art/order.webp)

### Name and direct addresses

Change the name in the network and add addresses that lead straight to one server.

![Dialog with the name and addresses of the server minigames](art/edit.webp)

### Take a server out

The server and its world stay. You can let people join it directly again.

![Question whether to take minigames out of the network](art/remove.webp)

### Fix a problem

Checks say in plain words what is wrong and offer a repair where one is possible.

![A warning that skyblock asks Mojang itself, with a Repair button](art/checks.webp)

### Set up the server list

Write the text, choose an icon and the number of players. The last change can be undone.

![Preview of the server list entry with colours, player number and Undo](art/list.webp)

### On a server behind the proxy

The same page says which network the server is in.

![The Hub server, in the network as hub](art/member.webp)

### Before there is a proxy

A server without any proxy to join says what is needed.

![A server that says you have no proxy yet](art/proxy.webp)

### Settings for the owner

The owner of the panel says how the proxy reaches servers.

![The settings of Network in the admin area](art/admin.webp)

### The kind of an egg

On the page of each egg the owner can say whether its servers are proxies or go behind one.

![The Network field on the page of an egg](art/egg.webp)

### In Arabic and on a phone

<img src="art/arabic.webp" width="66%" alt="The proxy network page in Arabic, from right to left"> <img src="art/phone.webp" width="26%" alt="The proxy network page on a phone">

## Install

    byp install https://github.com/byteprinthq/network

You need Pterodactyl v2 and [byp](https://github.com/byteprinthq/byteprint). Without byp: take the `.byp` file from the newest release, rename it to
`.pteroext` and upload it under Admin, Extensions. The queue worker of the panel has to run, as the panel itself needs it.

## With Plans

With the extension [Plans](https://github.com/byteprinthq/plans) the owner of the panel decides per game and egg where this page is open and how many servers a proxy may connect. Networks that are there stay as they are; only one more server is refused, and a server where Network is closed cannot be added to one. Servers written into the proxy by hand count, but are not taken away. `tests/plans.php` tries this with a stand-in.

## Settings

Admin, Extensions, Network:

| Setting | At the start | |
| --- | --- | --- |
| How a proxy reaches servers on the same node | by the name of the container | Wings puts all servers of a node into one Docker network, where each is found by its UUID. Choose the port when `enable_icc` is off in Wings |
| Address of the node inside the network of Wings | `172.18.0.1` | `docker.network.interface` in the `config.yml` of Wings. Only for ports on 127.0.0.1 with the second way |
| Show how many people are on | on | Off: the panel asks no game port |
| People may move a server to a private port | off | Administrators always may. Needs a free allocation with the address 127.0.0.1 on the node |

On the page of every egg (Admin, Eggs) you choose whether its servers are proxies, servers that can be behind one, or neither. At the start the egg is
recognised by its name and start command.

## Rights

| Right | |
| --- | --- |
| `ext.network.view` | See the network. Also needs the rights to list and read files of the proxy |
| `ext.network.change` | Add, arrange, remove, change settings |

Before each server of a restart, the right to restart it is looked at again.

Changing also needs the right to read, create and change files on the proxy **and** on each server that is changed, deleting files to take a change back,
and start or restart for the buttons that do this. Servers a person has no access to are never named: if one is in the network, only the
address from the file is shown.

## What leaves your panel

Nothing goes to other services. The panel asks your own servers at their game port how many people are on, as the server list of the game does. You can
switch that off.

## Limits

- Between nodes the public address and port of the server are used. The firewall between them is up to you.
- Settings of plugins, of a load balancer or of `[servers]` entries that are not servers of this panel are left alone.
- Minecraft before 1.13 cannot check the secret of Velocity and is not added to it.
- FabricProxy-Lite lets nobody in without a proxy. Remove the mod before you use such a server alone again.
- A move to a private port can only be undone while the old port is free. If another server has it by then, the page says so and changes nothing.
- Files with YAML anchors or other rare forms are not changed; the page says so.
- The panel's own activity page shows its sentences only in English. For any other language it needs the extension [Languages](https://github.com/byteprinthq/languages); the pages of this extension do not.

## Remove it

    byp remove network

Remove it while it is switched on. It then takes its table and everything in it away. Your networks go on as they are, because everything stands in the files of
your servers, and the lines in the activity log of the servers stay, like those of the panel.

If you switched it off before, it cannot do that: the table `network_changes` stays in the database. Settings in it are encrypted. Switch it on again before you
remove it (`byp on network`), then nothing stays. Removed already? `byp undo network`, `byp on network`, `byp remove network`. The restore points byp makes before a
removal are copies of the database and hold what stood in it then. If the database is busy at that moment, the table is only emptied.

## Build it yourself

    byp dev

`php tests/units.php` checks the editors for the files. `tests/live.php` adds a server, moves it to a private port, lets things fail and takes
everything back, on real files of a test panel. `tests/ask.php` asks every route of an installed panel with and without rights.

## Made by Zrzur

This is part of [Byteprint](https://github.com/byteprinthq), a volunteer project by [Zrzur](https://zrzur.com), the open-source group chat for friends and communities.
Questions and wishes: the issues here, or the [Zrzur server](https://zrzur.cc/zrzur).

## Licence

[PolyForm Perimeter 1.0.0](LICENSE). Copyright (c) 2026 [Zrzur](https://zrzur.com). In plain words (the licence itself is what counts):

- You may use it for free, also on a panel you earn money with.
- You may read the code, change it for yourself, and send changes back.
- You may not sell it, sell a changed version, or offer something in its place, not even for free.
- The notice with our name stays in every copy.
- Parts that came from others keep their own licence. They are named in the file.

The source is open to read; it is not "open source" in the sense of the Open Source Initiative, because of the third point.
