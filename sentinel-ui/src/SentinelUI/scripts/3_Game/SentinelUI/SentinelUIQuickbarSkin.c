// Sentinel colours on the quickbar tiles. Must live in 3_Game, next to DayZ's InventoryGrid: the client
// will not compile a modded InventoryGrid from 5_Mission.
#ifndef SERVER
modded class InventoryGrid
{
    override void GenerateQuickBarBackgroundTiles(int count)
    {
        super.GenerateQuickBarBackgroundTiles(count);

        // shortcut: tiles are built once per HUD; a server that turns the skin off sees vanilla tiles after relog.
        if (!SentinelUISkin.IsEnabled())
        {
            return;
        }

        for (int i = 0; i < m_BackgroundWidgets.Count(); i++)
        {
            Widget tile = m_BackgroundWidgets.GetElement(i);
            tile.SetColor(ARGB(120, 26, 5, 5));
            Widget label = tile.FindAnyWidget("LabelTR");
            if (label)
            {
                label.SetColor(ARGB(255, 255, 158, 20));
            }
        }
    }
}
#endif
