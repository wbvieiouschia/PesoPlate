-- Step 3: recipes with real source credit. Run in the Supabase SQL Editor after 001 and 002.
-- Ingredient lists, amounts and cost estimates come from the source article (Woman.ph, 2024).
-- Cooking steps are rewritten in PesoPlate's own words. Servings and times are PesoPlate estimates.
alter table recipes add column if not exists steps jsonb not null default '[]';
alter table recipes add column if not exists summary text;

-- Ensure every ingredient referenced by the recipes exists in `ingredients`.
insert into ingredients (name, unit, category)
select v.name, v.unit, 'recipe'
from (values
  ('mung beans (monggo)','cup'),('water','cups'),('onion','medium'),('garlic','cloves'),
  ('tomato','medium'),('fish sauce','tbsp'),('malunggay or spinach leaves','cup'),
  ('carrot (optional)','small'),('cooking oil','tbsp'),('salt and pepper','to taste'),
  ('chicharon, crushed','cup'),('togue (bean sprouts)','cup'),('carrot','small'),
  ('soy sauce','tbsp'),('eggplants','medium'),('eggs',''),('kangkong','bunch'),
  ('vinegar','tbsp'),('tilapia or bangus','medium'),('tomatoes','medium'),
  ('ampalaya (bitter melon)','medium'),('miso paste','tbsp'),('firm tofu, cubed','block'),
  ('spinach or other leafy greens','cup')
) as v(name, unit)
where not exists (select 1 from ingredients i where lower(i.name) = lower(v.name));

alter table recipe_ingredients enable row level security;
drop policy if exists "public read" on recipe_ingredients;
create policy "public read" on recipe_ingredients for select using (true);

delete from recipes where source_name = 'Woman.ph';

insert into recipes (title, summary, source_name, source_url, cook_time_min, base_servings, equipment, dietary, allergens, steps) values
('Ginisang monggo','Mung beans in a garlicky tomato sauce with leafy greens.','Woman.ph','https://woman.ph/10-filipino-dishes-that-are-healthy-and-easy-to-make-at-home/',50,4,'{stove}','{no_pork}','{fish}',
 '["Rinse the mung beans and boil them in the water until they are soft enough to mash, about 30 to 40 minutes. Add a splash more water if the pot runs dry.","While the beans cook, fry the garlic, onion and tomato in oil until soft and fragrant.","Stir the fried mix into the beans with the fish sauce and let it bubble gently for 5 to 10 minutes.","Add the malunggay or spinach, and the carrot if you are using it, and cook 3 to 5 minutes more.","Season with salt and pepper and serve hot over rice."]'),
('Ginisang monggo with chicharon','Creamy mung beans topped with crunchy pork rind.','Woman.ph','https://woman.ph/10-filipino-dishes-that-are-healthy-and-easy-to-make-at-home/',50,4,'{stove}','{}','{fish}',
 '["Boil the mung beans in the water until soft, 30 to 40 minutes.","Fry the garlic, onion and tomato in oil until fragrant.","Combine the beans and the fried mix, add the fish sauce, and simmer 5 to 10 minutes.","Crush the chicharon over the top just before serving so it stays crisp."]'),
('Ginisang togue','Quick stir-fried bean sprouts with carrot.','Woman.ph','https://woman.ph/10-filipino-dishes-that-are-healthy-and-easy-to-make-at-home/',10,2,'{stove}','{vegetarian,no_pork}','{soy}',
 '["Heat the oil and fry the garlic and onion until fragrant.","Add the sliced carrot and cook for about 2 minutes.","Toss in the bean sprouts and soy sauce and stir-fry about 3 minutes, until tender but still crunchy.","Season with salt and pepper and serve with rice."]'),
('Tortang talong','Charred eggplant dipped in seasoned egg and pan-fried.','Woman.ph','https://woman.ph/10-filipino-dishes-that-are-healthy-and-easy-to-make-at-home/',25,2,'{stove}','{vegetarian,no_pork}','{egg,soy}',
 '["Char the eggplants over an open flame or under a broiler until the skin blackens and the flesh is soft. Let them cool, then peel.","Beat the eggs with the chopped onion, soy sauce, salt and pepper.","Press each eggplant flat with a fork, keeping the stem on, and coat both sides in the egg mix.","Fry in hot oil for 3 to 4 minutes per side until golden. Serve with rice."]'),
('Adobong kangkong','A meatless adobo with water spinach, soy sauce and vinegar.','Woman.ph','https://woman.ph/10-filipino-dishes-that-are-healthy-and-easy-to-make-at-home/',15,2,'{stove}','{vegetarian,no_pork}','{soy}',
 '["Fry the garlic and onion in oil until soft and fragrant.","Pour in the soy sauce and vinegar and let them simmer a few minutes without stirring so the vinegar mellows.","Add the kangkong and cook 3 to 4 minutes until just tender.","Adjust with salt and pepper and serve with rice."]'),
('Paksiw na isda','Fish simmered in vinegar with tomato and onion.','Woman.ph','https://woman.ph/10-filipino-dishes-that-are-healthy-and-easy-to-make-at-home/',20,2,'{stove}','{no_pork}','{fish,soy}',
 '["Put the fish, onion, tomato, vinegar, soy sauce and water in a pot together.","Bring to a boil, then turn the heat low and simmer 10 to 15 minutes until the fish is cooked through.","Season with salt and pepper and serve with rice and a spoonful of the broth."]'),
('Ginisang ampalaya with egg','Bitter melon sautéed with tomato and scrambled egg.','Woman.ph','https://woman.ph/10-filipino-dishes-that-are-healthy-and-easy-to-make-at-home/',25,2,'{stove}','{vegetarian,no_pork}','{egg,soy}',
 '["Slice the ampalaya thin, rub it with salt, wait 10 minutes, then rinse to take out some of the bitterness.","Fry the garlic, onion and tomato in oil until soft.","Add the ampalaya and cook about 5 minutes until tender.","Push everything to one side, pour the beaten eggs into the space, and scramble them, then mix it all together.","Season with soy sauce, salt and pepper and serve with rice."]'),
('Ginisang tokwa with miso','Golden fried tofu in a savory miso and tomato sauce.','Woman.ph','https://woman.ph/10-filipino-dishes-that-are-healthy-and-easy-to-make-at-home/',20,2,'{stove}','{vegetarian,no_pork}','{soy}',
 '["Fry the cubed tofu in oil until golden on all sides, then set it aside.","In the same pan, fry the garlic, onion and tomato until soft.","Stir in the miso and soy sauce with a little water and simmer a couple of minutes to make a sauce.","Return the tofu, add the greens, and cook until they wilt. Season and serve with rice."]');

insert into recipe_ingredients (recipe_id, ingredient_id, quantity, unit, est_cost)
select r.id, i.id, v.qty, v.unit, v.cost from recipes r join (values
 ('Ginisang monggo','mung beans (monggo)',1,'cup',20),('Ginisang monggo','water',2,'cups',0),('Ginisang monggo','onion',1,'medium',5),('Ginisang monggo','garlic',3,'cloves',2),('Ginisang monggo','tomato',1,'medium',7),('Ginisang monggo','fish sauce',1,'tbsp',5),('Ginisang monggo','malunggay or spinach leaves',0.5,'cup',10),('Ginisang monggo','carrot (optional)',1,'small',8),('Ginisang monggo','cooking oil',1,'tbsp',3),('Ginisang monggo','salt and pepper',0,'to taste',0),
 ('Ginisang monggo with chicharon','mung beans (monggo)',1,'cup',20),('Ginisang monggo with chicharon','water',2,'cups',0),('Ginisang monggo with chicharon','onion',1,'small',5),('Ginisang monggo with chicharon','garlic',3,'cloves',2),('Ginisang monggo with chicharon','tomato',1,'medium',7),('Ginisang monggo with chicharon','fish sauce',1,'tbsp',3),('Ginisang monggo with chicharon','chicharon, crushed',1,'cup',20),('Ginisang monggo with chicharon','cooking oil',1,'tbsp',3),('Ginisang monggo with chicharon','salt and pepper',0,'to taste',0),
 ('Ginisang togue','togue (bean sprouts)',1,'cup',15),('Ginisang togue','onion',1,'medium',5),('Ginisang togue','garlic',3,'cloves',2),('Ginisang togue','carrot',1,'small',8),('Ginisang togue','soy sauce',1,'tbsp',2),('Ginisang togue','cooking oil',1,'tbsp',3),('Ginisang togue','salt and pepper',0,'to taste',0),
 ('Tortang talong','eggplants',2,'medium',20),('Tortang talong','eggs',2,'',10),('Tortang talong','onion',1,'small',5),('Tortang talong','soy sauce',1,'tbsp',2),('Tortang talong','salt and pepper',0,'to taste',1),('Tortang talong','cooking oil',2,'tbsp',2),
 ('Adobong kangkong','kangkong',1,'bunch',20),('Adobong kangkong','garlic',2,'cloves',2),('Adobong kangkong','onion',1,'small',5),('Adobong kangkong','soy sauce',2,'tbsp',3),('Adobong kangkong','vinegar',1,'tbsp',2),('Adobong kangkong','cooking oil',1,'tbsp',3),('Adobong kangkong','salt and pepper',0,'to taste',0),
 ('Paksiw na isda','tilapia or bangus',1,'medium',35),('Paksiw na isda','tomatoes',2,'medium',7),('Paksiw na isda','onion',1,'small',5),('Paksiw na isda','vinegar',2,'tbsp',2),('Paksiw na isda','soy sauce',1,'tbsp',2),('Paksiw na isda','water',1,'cup',0),('Paksiw na isda','salt and pepper',0,'to taste',0),
 ('Ginisang ampalaya with egg','ampalaya (bitter melon)',1,'medium',10),('Ginisang ampalaya with egg','eggs',2,'',10),('Ginisang ampalaya with egg','onion',1,'small',5),('Ginisang ampalaya with egg','garlic',2,'cloves',2),('Ginisang ampalaya with egg','tomato',1,'',7),('Ginisang ampalaya with egg','soy sauce',1,'tbsp',3),('Ginisang ampalaya with egg','cooking oil',1,'tbsp',3),('Ginisang ampalaya with egg','salt and pepper',0,'to taste',0),
 ('Ginisang tokwa with miso','miso paste',1,'tbsp',10),('Ginisang tokwa with miso','firm tofu, cubed',1,'block',25),('Ginisang tokwa with miso','onion',1,'small',5),('Ginisang tokwa with miso','garlic',2,'cloves',2),('Ginisang tokwa with miso','tomato',1,'small',7),('Ginisang tokwa with miso','spinach or other leafy greens',1,'cup',10),('Ginisang tokwa with miso','soy sauce',1,'tbsp',3),('Ginisang tokwa with miso','cooking oil',1,'tbsp',3)
) as v(title,name,qty,unit,cost) on v.title = r.title
join ingredients i on lower(i.name) = lower(v.name);
