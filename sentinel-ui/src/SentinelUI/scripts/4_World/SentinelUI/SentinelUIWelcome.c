// First-login rules window. The server decides who has seen it and sends the text;
// the client only shows it (SentinelUIWelcomeMenu).
class SentinelUIWelcome
{
    static const string SEEN_FILE = "$profile:SentinelUI/welcome_seen.txt";
    // Optional: put your own text here to replace the default without a mod update.
    static const string TEXT_FILE = "$profile:SentinelUI/welcome.txt";
    protected static ref TStringArray s_Seen;

    // Server: send the rules to a player who has never had them.
    // shortcut: marked seen when sent, not when closed; a player who drops in the same second misses it. Add a close acknowledgement if that matters.
    static void SendIfFirstTime(PlayerBase player)
    {
        PlayerIdentity identity = player.GetIdentity();
        if (!identity)
        {
            return;
        }

        LoadSeen();
        string uid = identity.GetId();
        if (s_Seen.Find(uid) != -1)
        {
            return;
        }

        s_Seen.Insert(uid);
        MakeDirectory("$profile:SentinelUI");
        FileHandle seen = OpenFile(SEEN_FILE, FileMode.APPEND);
        if (seen != 0)
        {
            FPrintln(seen, uid);
            CloseFile(seen);
        }

        Param1<string> payload = new Param1<string>(GetText());
        GetGame().RPCSingleParam(player, SentinelUIZoneProtocol.RPC_WELCOME, payload, true, identity);
        Print("[SentinelUI] welcome rules sent to " + identity.GetName());
    }

    protected static void LoadSeen()
    {
        if (s_Seen)
        {
            return;
        }

        s_Seen = new TStringArray();
        FileHandle file = OpenFile(SEEN_FILE, FileMode.READ);
        if (file == 0)
        {
            return;
        }

        string line;
        while (FGets(file, line) >= 0)
        {
            line.TrimInPlace();
            if (line != "")
            {
                s_Seen.Insert(line);
            }
        }
        CloseFile(file);
    }

    protected static string GetText()
    {
        FileHandle file = OpenFile(TEXT_FILE, FileMode.READ);
        if (file != 0)
        {
            string text;
            string line;
            while (FGets(file, line) >= 0)
            {
                text += line + "\n";
            }
            CloseFile(file);
            if (text.Trim() != "")
            {
                return text;
            }
        }

        string rules = "This server is protected by Sentinel. It watches PvP, zones and bases, and logs kills, damage and warnings for the admins.\n\n";
        rules += "ZONES\n";
        rules += "- PvP is only allowed inside PvP zones, against players in the same zone.\n";
        rules += "- Your current zone shows on your HUD, and the zones are drawn on the map.\n";
        rules += "- Admin and trader zones are always safe.\n\n";
        rules += "THE PURGE\n";
        rules += "- During the Purge the whole map is PvP, except admin and trader zones.\n";
        rules += "- Bases can only be damaged during the Purge.\n";
        rules += "- A siren and countdown warn you before it starts.\n\n";
        rules += "PUNISHMENTS\n";
        rules += "- Shooting a player where PvP is not allowed is blocked and gives you a warning.\n";
        rules += "- 1st and 2nd warning: your damage is blocked.\n";
        rules += "- 3rd warning: you are kicked from the server.";
        return rules;
    }
}

// Client: holds rules that arrived until MissionGameplay can open the window.
class SentinelUIWelcomeState
{
    protected static string s_Pending;

    static void Set(string text)
    {
        s_Pending = text;
    }

    static string Take()
    {
        string text = s_Pending;
        s_Pending = "";
        return text;
    }

    static bool HasPending()
    {
        return s_Pending != "";
    }
}
