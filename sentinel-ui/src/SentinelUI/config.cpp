class CfgPatches
{
    class SentinelUI
    {
        units[] = {};
        weapons[] = {};
        requiredVersion = 0.1;
        // Client-side mod: must never require the server-only Sentinel mod (SentinelServer),
        // otherwise the server ties SentinelUI to a mod clients do not have and kicks them.
        requiredAddons[] = {"DZ_Data", "DZ_Scripts", "DZ_Sounds_Effects", "DayZExpansion_Navigation_Scripts"};
    };
};

class CfgMods
{
    class SentinelUI
    {
        dir = "SentinelUI";
        name = "Sentinel UI";
        author = "Sentinel Project";
        version = "0.4.2-sentinel-ui";
        type = "mod";
        dependencies[] = {"Game", "World", "Mission"};

        class defs
        {
            class gameScriptModule
            {
                value = "";
                files[] = {"SentinelUI/scripts/3_Game/SentinelUI"};
            };

            class worldScriptModule
            {
                value = "";
                files[] = {"SentinelUI/scripts/4_World/SentinelUI"};
            };

            class missionScriptModule
            {
                value = "";
                files[] = {"SentinelUI/scripts/5_Mission/SentinelUI"};
            };
        };
    };
};

class CfgSoundShaders
{
    class SentinelUI_Purge_SoundShader
    {
        samples[] = {{"SentinelUI\sounds\purge_siren", 1}};
        volume = 1;
        range = 50;
        limitation = 0;
    };
};

class CfgSoundSets
{
    class SentinelUI_Purge_SoundSet
    {
        soundShaders[] = {"SentinelUI_Purge_SoundShader"};
        volumeFactor = 1;
        frequencyFactor = 1;
        spatial = 0;
    };
};
