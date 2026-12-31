<?php
/* Part of linkingtechnologies/worktable.
   Copyright (C) 2006-2026 Umberto Bresciani
   SPDX-License-Identifier: LGPL-3.0-only */

namespace LinkingTechnologies\Worktable;

/* One update of a worktable at a time, across requests. */
final class Lock
{
    // the locks this request holds: one update may go through another
    private static $held = array();

    private $folder;

    public function __construct(string $folder)
    {
        $this->folder = $folder;
    }

    /* Runs $update while no other request runs one with the same $name: two at once would take each
       other's temporary copy of the rows. The second one is refused, it does not wait. */
    public function run(string $name, callable $update)
    {
        $file = $this->folder . '/' . $name . '.lock';
        if (isset(self::$held[$file]))
            return $update();
        // the folder must not be one that is emptied; the system releases the lock of a request that dies
        $lock = fopen($file, 'c');
        if ($lock === false)
            throw new StorageError('the lock file of the worktable cannot be opened');
        if (!flock($lock, LOCK_EX | LOCK_NB)) {
            fclose($lock);
            throw new Conflict(Conflict::BUSY, 'the worktable is being updated by another request');
        }
        self::$held[$file] = true;
        try {
            return $update();
        } finally {
            unset(self::$held[$file]);
            fclose($lock);
        }
    }
}
