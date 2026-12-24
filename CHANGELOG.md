# Changelog

## 1.0.2

- A proxy whose program file is a web page saved by mistake says so, with the way out, instead of only asking to be started once

## 1.0.1

- Undo still works after the restart the page asks for. A Java server writes server.properties anew at every start, and that was taken as somebody having changed it

## 1.0.0

- A check for a Velocity that listens on another port than its server has, with the repair
- With Plans: open per game and egg; a limit for the servers behind one proxy.
- First version: a drawing of the network, servers added on both sides, checks with repairs, restarts in order, undo, the look in the server list
- Work in the background no longer lets the memory of the panel's queue grow from hour to hour
