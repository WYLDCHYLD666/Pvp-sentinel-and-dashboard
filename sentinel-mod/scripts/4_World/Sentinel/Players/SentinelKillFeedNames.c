// Expansion's kill feed calls its AI "AI Cyril (Svetloyarsk)". Drop the "AI " (2026-12-16).
// The server builds the text it sends to every player, so clients need no update.
class SentinelKillFeedNames
{
    static string WithoutAiPrefix(string name)
    {
        if (name.Length() > 3 && name.Substring(0, 3) == "AI ")
        {
            return name.Substring(3, name.Length() - 3);
        }
        return name;
    }
}

#ifdef EXPANSIONMOD
modded class ExpansionKillFeedModule
{
    override string GetIdentityName(Man player)
    {
        string name = super.GetIdentityName(player);
        // A real player has an identity; one who calls themselves "AI Bob" keeps that name.
        if (player.GetIdentity())
        {
            return name;
        }
        return SentinelKillFeedNames.WithoutAiPrefix(name);
    }
}
#endif
