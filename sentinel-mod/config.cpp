class CfgPatches
{
    class SentinelServer
    {
        units[] = {};
        weapons[] = {};
        requiredVersion = 0.1;
        requiredAddons[] =
        {
            "DZ_Data",
            "DZ_Scripts",
            // Load after SentinelUI so the UI bridge (#ifdef SentinelUI) can extend SentinelUIZoneProvider.
            // Safe: this is a server-only mod, so clients are never asked for it.
            "SentinelUI"
        };
    };
};

class CfgMods
{
    class SentinelServer
    {
        dir = "Sentinel";
        name = "Sentinel";
        picture = "";
        action = "https://sentineladmin.co.uk";
        hideName = 0;
        hidePicture = 0;
        credits = "Sentinel Project";
        author = "Sentinel Project";
        authorID = "0";
        version = "0.11.0-alpha12";
        type = "mod";

        dependencies[] =
        {
            "Game",
            "World",
            "Mission"
        };

        class defs
        {
            class gameScriptModule
            {
                value = "";
                files[] =
                {
                    "Sentinel/scripts/3_Game/Sentinel"
                };
            };

            class worldScriptModule
            {
                value = "";
                files[] =
                {
                    "Sentinel/scripts/4_World/Sentinel"
                };
            };

            class missionScriptModule
            {
                value = "";
                files[] =
                {
                    "Sentinel/scripts/5_Mission/Sentinel"
                };
            };
        };
    };
};
