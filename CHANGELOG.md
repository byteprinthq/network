# Changelog

## 1.1.3

- The README says that the button New secret on the page of the proxy does this, followed by a restart

## 1.1.2

- Every page of the panel starts faster: the addresses of Network are only read when somebody asks for them
- The settings stand in the language of the reader on the page Byteprint, in all seven languages

## 1.1.1

- In the newest versions of Chrome the page no longer breaks when one error message follows another

## 1.1.0

- A new forwarding secret with one press, written to the proxy and every server behind it
- A note when the proxy is Waterfall, which gets no more updates
- Start all and Stop all: the whole network with one press, the proxy last when starting and first when stopping
- Legacy (BungeeCord) forwarding works on Paper 26, which keeps the switch in config/paper-global.yml. Before, players were turned away and the page said the server was not linked
- The drawing no longer says Online while the head of the page says Starting

## 1.0.2

- A proxy whose program file is a web page saved by mistake says so, with the way out, instead of only asking to be started once

## 1.0.1

- Undo still works after the restart the page asks for. A Java server writes server.properties anew at every start, and that was taken as somebody having changed it

## 1.0.0

- A check for a Velocity that listens on another port than its server has, with the repair
- With Plans: open per game and egg; a limit for the servers behind one proxy.
- First version: a drawing of the network, servers added on both sides, checks with repairs, restarts in order, undo, the look in the server list
- Work in the background no longer lets the memory of the panel's queue grow from hour to hour
