class CfgPatches
{
    class SentinelUI
    {
        units[] = {};
        weapons[] = {};
        requiredVersion = 0.1;
        // Client-side mod: must never require the server-only Sentinel mod (SentinelServer),
        // otherwise the server ties SentinelUI to a mod clients do not have and kicks them.
        requiredAddons[] = {"DZ_Data", "DZ_Scripts", "DZ_Sounds_Effects", "DZ_Gear_Camping", "DayZExpansion_Navigation_Scripts"};
    };
};

class CfgMods
{
    class SentinelUI
    {
        dir = "SentinelUI";
        name = "Sentinel UI";
        author = "Sentinel Project";
        version = "0.6.2-sentinel-ui";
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

class CfgVehicles
{
    class Flag_Base;
    // Expansion lists every Flag_Base class with scope 2 in the territory flag menu, named after "color".
    // Keep the texture path: placed flags save it.
    class Sentinel_Flag: Flag_Base
    {
        scope = 2;
        color = "Sentinel";
        hiddenSelectionsTextures[] = {"\SentinelUI\gui\textures\flag\sentinel_flag_co.paa"};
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
    class SentinelUI_Restart_300_SoundShader { samples[] = {{"SentinelUI\sounds\restart_300", 1}}; volume = 1; range = 50; limitation = 0; };
    class SentinelUI_Restart_240_SoundShader { samples[] = {{"SentinelUI\sounds\restart_240", 1}}; volume = 1; range = 50; limitation = 0; };
    class SentinelUI_Restart_180_SoundShader { samples[] = {{"SentinelUI\sounds\restart_180", 1}}; volume = 1; range = 50; limitation = 0; };
    class SentinelUI_Restart_120_SoundShader { samples[] = {{"SentinelUI\sounds\restart_120", 1}}; volume = 1; range = 50; limitation = 0; };
    class SentinelUI_Restart_60_SoundShader { samples[] = {{"SentinelUI\sounds\restart_60", 1}}; volume = 1; range = 50; limitation = 0; };
    class SentinelUI_Restart_30_SoundShader { samples[] = {{"SentinelUI\sounds\restart_30", 1}}; volume = 1; range = 50; limitation = 0; };
    class SentinelUI_Restart_10_SoundShader { samples[] = {{"SentinelUI\sounds\restart_10", 1}}; volume = 1; range = 50; limitation = 0; };
    class SentinelUI_Restart_7s_SoundShader { samples[] = {{"SentinelUI\sounds\restart_7s", 1}}; volume = 1; range = 50; limitation = 0; };
    class SentinelUI_Restart_5s_SoundShader { samples[] = {{"SentinelUI\sounds\restart_5s", 1}}; volume = 1; range = 50; limitation = 0; };
    class SentinelUI_Restart_3s_SoundShader { samples[] = {{"SentinelUI\sounds\restart_3s", 1}}; volume = 1; range = 50; limitation = 0; };
    class SentinelUI_Restart_now_SoundShader { samples[] = {{"SentinelUI\sounds\restart_now", 1}}; volume = 1; range = 50; limitation = 0; };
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
    class SentinelUI_Restart_300_SoundSet { soundShaders[] = {"SentinelUI_Restart_300_SoundShader"}; volumeFactor = 1; frequencyFactor = 1; spatial = 0; };
    class SentinelUI_Restart_240_SoundSet { soundShaders[] = {"SentinelUI_Restart_240_SoundShader"}; volumeFactor = 1; frequencyFactor = 1; spatial = 0; };
    class SentinelUI_Restart_180_SoundSet { soundShaders[] = {"SentinelUI_Restart_180_SoundShader"}; volumeFactor = 1; frequencyFactor = 1; spatial = 0; };
    class SentinelUI_Restart_120_SoundSet { soundShaders[] = {"SentinelUI_Restart_120_SoundShader"}; volumeFactor = 1; frequencyFactor = 1; spatial = 0; };
    class SentinelUI_Restart_60_SoundSet { soundShaders[] = {"SentinelUI_Restart_60_SoundShader"}; volumeFactor = 1; frequencyFactor = 1; spatial = 0; };
    class SentinelUI_Restart_30_SoundSet { soundShaders[] = {"SentinelUI_Restart_30_SoundShader"}; volumeFactor = 1; frequencyFactor = 1; spatial = 0; };
    class SentinelUI_Restart_10_SoundSet { soundShaders[] = {"SentinelUI_Restart_10_SoundShader"}; volumeFactor = 1; frequencyFactor = 1; spatial = 0; };
    class SentinelUI_Restart_7s_SoundSet { soundShaders[] = {"SentinelUI_Restart_7s_SoundShader"}; volumeFactor = 1; frequencyFactor = 1; spatial = 0; };
    class SentinelUI_Restart_5s_SoundSet { soundShaders[] = {"SentinelUI_Restart_5s_SoundShader"}; volumeFactor = 1; frequencyFactor = 1; spatial = 0; };
    class SentinelUI_Restart_3s_SoundSet { soundShaders[] = {"SentinelUI_Restart_3s_SoundShader"}; volumeFactor = 1; frequencyFactor = 1; spatial = 0; };
    class SentinelUI_Restart_now_SoundSet { soundShaders[] = {"SentinelUI_Restart_now_SoundShader"}; volumeFactor = 1; frequencyFactor = 1; spatial = 0; };
};
