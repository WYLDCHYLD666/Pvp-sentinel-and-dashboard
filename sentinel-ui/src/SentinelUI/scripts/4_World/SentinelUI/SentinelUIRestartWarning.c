// Restart warnings: the server announces 5, 4, 3, 2, 1 minutes, 30 and 10 seconds before each
// restart time set on the dashboard (UTC "HH:MM"); the client counts down between announcements.
class SentinelUIRestartWarning
{
    static const int WINDOW_SECONDS = 300;

    // Seconds from secondOfDay (UTC) to the nearest restart time, 0 at the restart itself, -1 if none.
    static int SecondsUntilNextRestart(array<string> times, int secondOfDay)
    {
        int best = -1;

        if (!times)
        {
            return best;
        }

        foreach (string t : times)
        {
            if (t.Length() != 5)
            {
                continue;
            }

            int at = t.Substring(0, 2).ToInt() * 3600 + t.Substring(3, 2).ToInt() * 60;
            int wait = at - secondOfDay;

            if (wait < 0)
            {
                wait += 86400;
            }

            if (best < 0 || wait < best)
            {
                best = wait;
            }
        }

        return best;
    }

    // The announcement a countdown of `remaining` seconds belongs to (300, 240, 180, 120, 60, 30, 10), or 0 outside the window.
    static int StepFor(int remaining)
    {
        if (remaining < 0 || remaining > WINDOW_SECONDS)
        {
            return 0;
        }

        if (remaining <= 10)
        {
            return 10;
        }

        if (remaining <= 30)
        {
            return 30;
        }

        return ((remaining + 59) / 60) * 60;
    }

    static void SelfCheck()
    {
        array<string> times = {"00:00", "06:00"};
        int failures;

        if (SecondsUntilNextRestart(times, 5 * 3600 + 55 * 60) != 300) failures++;
        if (SecondsUntilNextRestart(times, 23 * 3600 + 59 * 60) != 60) failures++;
        if (SecondsUntilNextRestart(times, 6 * 3600) != 0) failures++;
        if (SecondsUntilNextRestart(new array<string>, 100) != -1) failures++;
        if (StepFor(300) != 300 || StepFor(241) != 300 || StepFor(240) != 240) failures++;
        if (StepFor(61) != 120 || StepFor(60) != 60 || StepFor(31) != 60) failures++;
        if (StepFor(30) != 30 || StepFor(11) != 30 || StepFor(10) != 10 || StepFor(0) != 10) failures++;
        if (StepFor(301) != 0 || StepFor(-1) != 0) failures++;

        Print("[SentinelUI] restart warning self-check failures=" + failures.ToString());
    }
}

// Client side: the latest announcement, turned into an end time the banner counts down to.
class SentinelUIRestartState
{
    protected static int s_Sequence;
    protected static int s_Seconds;
    protected static int s_EndMs;

    static void Apply(int seconds)
    {
        s_Seconds = seconds;
        s_EndMs = GetGame().GetTime() + seconds * 1000;
        s_Sequence++;
    }

    static void Reset()
    {
        s_Sequence = 0;
        s_Seconds = 0;
        s_EndMs = 0;
    }

    static int GetSequence()
    {
        return s_Sequence;
    }

    static int GetSeconds()
    {
        return s_Seconds;
    }

    static int GetRemainingSeconds()
    {
        return Math.Ceil((s_EndMs - GetGame().GetTime()) / 1000.0);
    }
}
