Scriptname CHIM_SharmatOStimPlayerAlias extends ReferenceAlias
{Player alias script for CHIM_SharmatOStim.esp.
Re-registers OStim mod events and clears stale scene/mouth locks on every game load.}

CHIM_SharmatOStimQuest Property MainQuest Auto

Event OnInit()
    If MainQuest != None
        MainQuest.RegisterAllEvents()
    EndIf
EndEvent

Event OnPlayerLoadGame()
    Debug.Trace("[CHIM-SharmatOStim] PlayerAlias: OnPlayerLoadGame")
    If MainQuest != None
        MainQuest.OnGameLoadedReset()
    Else
        CHIM_API.ClearActorStateForAll("sharmat-ostim.in_scene")
    EndIf
EndEvent
